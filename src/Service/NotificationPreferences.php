<?php declare(strict_types=1);

/***********************************************************************
 * This file is part of MessageHub for BASE3 Framework.
 *
 * MessageHub implements queue-based messaging for BASE3 applications.
 * It manages templates, retries, deliveries and transport discovery.
 * Transport-neutral contracts are defined by MessagingFoundation.
 *
 * Developed by Daniel Dahme
 * Licensed under GPL-3.0-or-later
 * https://www.gnu.org/licenses/gpl-3.0.en.html
 *
 * https://base3.de/v/messagehub
 * https://github.com/ddbase3/MessageHub
 **********************************************************************/

namespace Base3\MessageHub\Service;

use Base3\CoreFoundation\Authorization\Api\IAuthorizationService;
use Base3\CoreFoundation\Authorization\Dto\AuthorizationRequest;
use Base3\CoreFoundation\Authorization\Dto\SubjectReference;
use Base3\CoreFoundation\Settings\Api\ISettingsStore;
use Base3\CoreFoundation\Usermanager\Api\IUsermanager;
use Base3\CoreFoundation\Usermanager\Permission;
use Base3\CoreFoundation\Usermanager\User;
use Base3\MessageHub\SettingsTab\MessengerSettingsTab;
use Base3\MessageHub\SettingsTab\MynotificationsSettingsTab;
use Base3\MessagingFoundation\Api\IMessageTemplateRepository;
use Base3\MessagingFoundation\Api\IMessageTransportRegistry;
use Base3\MessagingFoundation\Dto\Message;
use Base3\MessagingFoundation\Dto\MessageTemplate;
use RuntimeException;

final class NotificationPreferences {

	private const GROUP = 'messaging_preferences';

	public function __construct(
		private readonly IUsermanager $users,
		private readonly IAuthorizationService $authorization,
		private readonly ISettingsStore $settings,
		private readonly IMessageTemplateRepository $templates,
		private readonly IMessageTransportRegistry $transports,
		private readonly ?MailingConfiguration $mailings = null,
		private readonly ?\Base3\CoreFoundation\Usermanager\Api\IAudienceCatalog $audiences = null
	) {}

	public function current(string $feature): User {
		$user = $this->users->getUser();
		if (!$user instanceof User || !$this->allowed($feature)) {
			throw new RuntimeException('Access denied.');
		}
		$this->owner($user);
		return $user;
	}

	private function allowed(string $feature, ?User $recipient = null): bool {
		$authority = $this->authorization->getDefaultAuthority();
		return $this->authorization->decide(
			new AuthorizationRequest(
				$authority,
				Permission::for('feature', $feature),
				subject: $recipient === null ? null :
			new SubjectReference($authority, 'user', (string)$recipient->id)
			)
		)->isAllowed();
	}

	/**
	 * Stable within the host authority for the entire account lifetime.
	 */
	public function ownerKey(string $id): string {
		$authority = $this->authorization->getDefaultAuthority();
		if (trim($authority) === '' || trim($id) === '' || $id === 'internal') {
			throw new RuntimeException('Invalid user identity.');
		}
		return hash('sha256', json_encode([$authority, $id], JSON_THROW_ON_ERROR));
	}

	public function owner(User $user): string {
		return $this->ownerKey((string)$user->id);
	}

	public function recipient(string $id): User {
		$this->ownerKey($id);
		$user = $this->users->getUserById($id);
		if (!$user instanceof User || (string)$user->id !== $id) {
			throw new RuntimeException('Unverified recipient.');
		}
		return $user;
	}

	private function options(User $user, MessageTemplate $template): array {
		$allowed = $template->getAllowedTransports();
		$defaults = $template->getDefaultTransports();
		if (!$allowed) {
			$allowed = array_keys($this->transports->getTransports());
			$defaults = [$template->getDefaultTransport() ?: $this->transports->getDefaultTransportName()];
		}
		$targets = [];
		$mailChannels = [];
		foreach ($allowed as $name) {
			$transport = $this->transports->getTransport($name);
			$settings = $this->transports->getTransportSettings($name);
			if (!$transport || !filter_var($settings['enabled'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
				continue;
			}
			$kind = $transport->personalDestination();
			$address = '';
			if ($kind === 'user' && $this->allowed(MessengerSettingsTab::getName(), $user)) {
				$address = (string)$user->id;
			} elseif ($kind === 'email' && filter_var($user->email, FILTER_VALIDATE_EMAIL)) {
				$address = (string)$user->email;
			} elseif (in_array($kind, ['phone', 'chat'], true)) {
				$entries = json_decode((string)($settings['verified_destinations'] ?? ''), true);
				$entry = $entries[(string)$user->id] ?? null;
				if (is_array($entry) && is_string($entry['address'] ?? null)
					&& preg_match(
						$kind === 'phone' ? '/^\+[1-9][0-9]{6,14}$/D' : '/^[1-9][0-9]{0,18}$/D',
						$entry['address']
					)) {
					$address = $entry['address'];
				}
			}
			if ($address !== '') {
				$targets[$name] = $address;
				if ($kind === 'email') $mailChannels[] = $name;
			}
		}
		$record = $this->settings->get(
			self::GROUP,
			$this->owner($user),
			[]
		)['templates'][$template->getId()] ?? [];
		$selected = $record['channels'] ?? $defaults;
		if (!is_array($selected)) {
			throw new RuntimeException('Invalid personal selection.');
		}
		return [
			'targets' => $targets,
			'mail' => $mailChannels,
			'defaults' => $defaults,
			'custom' => array_key_exists(
				'channels',
				$record
			),
			'selected' => $selected
		];
	}

	public function rows(): array {
		$user = $this->current(MynotificationsSettingsTab::getName());
		$rows = [];
		foreach ($this->templates->listAll() as $template) {
			if (!$template->isEnabled() || $template->getScopeType() !== 'global') continue;
			$options = $this->options($user, $template);
			$channels = array_keys($options['targets']);
			$rows[] = [
				'id' => $template->getId(),
				'name' => $template->getTypeName(),
				'label' => $template->getLabel(),
				'channels' => $channels,
				'mail' => $options['mail'],
				'custom' => $options['custom'],
				'selected' => $options['custom'] ? $options['selected'] : array_values(
					array_intersect(
						$options['selected'],
						$channels
					)
				),
				'defaults' => array_values(array_intersect($options['defaults'], $channels))
			];
		}
		return $rows;
	}

	public function save(string $id, ?array $selection): void {
		$this->persistChoice($this->current(MynotificationsSettingsTab::getName()), $id, $selection);
	}

	/**
	 * Apply a verified owner's approved channel choice using the same validation
	 * as personal settings. An empty list explicitly opts out; null resets.
	 * @param string $nativeId Exact native account ID, authorized by the caller
	 * @param string $id Exact template identifier
	 * @param array|null $selection Selected available channels or reset
	 * @return void
	 * @throws RuntimeException On invalid selection or unavailable template
	 */
	public function saveForOwner(string $nativeId, string $id, ?array $selection): void {
		$this->persistChoice($this->recipient($nativeId), $id, $selection);
	}

	private function persistChoice(User $user, string $id, ?array $selection): void {
		$template = $this->templates->getById($id);
		if (!$template || !$template->isEnabled() || $template->getScopeType() !== 'global') {
			throw new RuntimeException('Unavailable message type.');
		}
		$key = $this->owner($user);
		$account = $this->settings->get(self::GROUP, $key, []);
		if ($selection === null) {
			unset($account['templates'][$id]);
		} else {
			$options = $this->options($user, $template);
			foreach ($selection as $name) {
				if (!is_string($name) || !isset($options['targets'][$name])) {
					throw new RuntimeException('Unavailable destination.');
				}
			}
			if (count(array_intersect($options['mail'], $selection)) > 1) {
				throw new RuntimeException('Choose only one email provider.');
			}
			$account['templates'][$id] = ['channels' => array_values(array_unique($selection))];
		}
		if (empty($account['templates'])) {
			$this->settings->remove(self::GROUP, $key);
		} else {
			$this->settings->set(self::GROUP, $key, $account);
		}
		$this->settings->save();
	}

	/**
	 * Return raw account choices and verified destinations, even when a
	 * template or transport is disabled. Never export transport configuration.
	 * @param string $id Exact verified native account ID
	 * @return array<string,array<string,mixed>> Records keyed for stable pagination
	 * @throws \Throwable On invalid stored personal settings
	 */
	public function privacyRecords(string $id): array {
		$account = $this->settings->get(self::GROUP, $this->ownerKey($id), []);
		$records = [];
		$templates = $account['templates'] ?? [];
		if (!is_array($templates)) {
			throw new RuntimeException('Invalid personal selection.');
		}
		foreach ($templates as $templateId => $record) {
			if (!is_array($record) || !is_array($record['channels'] ?? null) || !array_is_list($record['channels'])) {
				throw new RuntimeException('Invalid personal selection.');
			}
			foreach ($record['channels'] as $channel) {
				if (!is_string($channel)) {
					throw new RuntimeException('Invalid personal selection.');
				}
			}
			$records['choice:' . $templateId] = [
				'kind' => 'notification_choice',
				'template_id' => (string)$templateId,
				'channels' => $record['channels']
			];
		}
		foreach ($this->settings->getGroup('messaging_transports') as $name => $settings) {
			if (!isset($settings['verified_destinations']) || $settings['verified_destinations'] === '') {
				continue;
			}
			$entries = json_decode(
				(string)$settings['verified_destinations'],
				true,
				512,
				JSON_THROW_ON_ERROR
			);
			if (!is_array($entries)) {
				throw new RuntimeException('Invalid verified destinations.');
			}
			if (!array_key_exists($id, $entries)) {
				continue;
			}
			$entry = $entries[$id];
			if (!is_array($entry) || !is_string($entry['address'] ?? null)) {
				throw new RuntimeException('Invalid verified destination.');
			}
			$records['destination:' . $name] = [
				'kind' => 'verified_destination',
				'transport_name' => (string)$name,
				'address' => $entry['address']
			];
		}
		foreach ($this->mailings?->referencesForUser($id) ?? [] as $mailing) {
			$records['mailing:' . $mailing] = ['kind'=>'mailing_assignment','mailing_id'=>$mailing];
		}
		ksort($records, SORT_STRING);
		return $records;
	}

	/**
	 * Remove all choices and verified destinations, including disabled transports and removed templates.
	 */
	public function eraseUser(string $id): void {
		$key = $this->ownerKey($id);
		$updates = [];
		foreach ($this->settings->getGroup('messaging_transports') as $name => $settings) {
			if (!isset($settings['verified_destinations']) || $settings['verified_destinations'] === '') continue;
			$entries = json_decode(
				(string)$settings['verified_destinations'],
				true,
				512,
				JSON_THROW_ON_ERROR
			);
			if (!is_array($entries)) throw new RuntimeException('Invalid verified destinations.');
			if (!array_key_exists($id, $entries)) continue;
			unset($entries[$id]);
			$settings['verified_destinations'] = json_encode((object)$entries, JSON_THROW_ON_ERROR);
			$updates[$name] = $settings;
		}
		$this->settings->remove(self::GROUP, $key);
		foreach ($updates as $name => $settings) $this->settings->set('messaging_transports', $name, $settings);
		$this->settings->save();
		$this->mailings?->eraseUserReferences($id);
	}

	public function destinations(User $user, Message $message, bool $requireAvailable = true): array {
		$template = $this->templates->getByType($message->getTypeName());
		if (!$template || !$template->isEnabled()) {
			if (!$requireAvailable) return [];
			throw new RuntimeException('Unavailable template.');
		}
		$options = $this->options($user, $template);
		$targets = array_intersect_key($options['targets'], array_flip($options['selected']));
		if ($requireAvailable && !$targets && !($options['custom'] && $options['selected'] === [])) {
			throw new RuntimeException('No selected destination is available.');
		}
		return $targets;
	}

	public function stillAllowed(Message $message, string $transport): bool {
		$metadata = $message->getMetadata();
		if (!isset($metadata['notification_user'])) return !isset($metadata['mailing']) && $transport !== 'inapp';
		$identity = $metadata['notification_user'];
		if (!is_array($identity) || !is_string($identity['id'] ?? null) || !is_string($identity['owner'] ?? null)) return false;
		$user = $this->recipient($identity['id']);
		if (isset($metadata['mailing'])) {
			$marker = $metadata['mailing'];
			if (!is_array($marker) || !is_string($marker['id'] ?? null) || $marker['id'] !== $message->getTypeName()
				|| !in_array(
					$marker['mode'] ?? null,
					[
						'regular',
						'test'
					],
					true
				) || !$this->mailings || !$this->audiences) return false;
			try {
				$definition = $this->mailings->definition($marker['id']);
				$settings = $this->mailings->effective($definition);
			} catch (\InvalidArgumentException) { return false; }
			if ($marker['mode'] === 'regular' && !$this->audiences->matchesAudience(
				$user,
				$settings['audience']
			)) return false;
		}
		$recipients = $message->getRecipients();
		return hash_equals($this->owner($user), $identity['owner']) && count($recipients) === 1
			&& ($this->destinations(
				$user,
				$message,
				false
			)[$transport] ?? null) === $recipients[0]->getAddress();
	}
}
