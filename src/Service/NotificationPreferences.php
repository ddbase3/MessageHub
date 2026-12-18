<?php declare(strict_types=1);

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
		private readonly IMessageTransportRegistry $transports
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
		return $this->authorization->decide(new AuthorizationRequest($authority,
			Permission::for('feature', $feature), subject: $recipient === null ? null :
			new SubjectReference($authority, 'user', (string)$recipient->userid)))->isAllowed();
	}

	public function owner(User $user): string {
		if (trim((string)$user->id) === '' || trim((string)$user->userid) === '' || $user->userid === 'internal') {
			throw new RuntimeException('Invalid user identity.');
		}
		return hash('sha256', json_encode([$this->authorization->getDefaultAuthority(), (string)$user->id,
			(string)$user->userid], JSON_THROW_ON_ERROR));
	}

	public function recipient(string $id, string $login): User {
		if ($login === '' || $id === '' || $login === 'internal') {
			throw new RuntimeException('Missing recipient identity.');
		}
		$user = $this->users->getUserById($id);
		if (!$user || (string)$user->id !== $id || (string)$user->userid !== $login) {
			throw new RuntimeException('Unverified recipient.');
		}
		return $user;
	}

	private function key(User $user, MessageTemplate $template): string {
		return hash('sha256', $this->owner($user) . '/' . $template->getId());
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
				if (is_array($entry) && ($entry['login'] ?? null) === (string)$user->userid
					&& is_string($entry['address'] ?? null)
					&& preg_match($kind === 'phone' ? '/^\+[1-9][0-9]{6,14}$/D' : '/^[1-9][0-9]{0,18}$/D', $entry['address'])) {
					$address = $entry['address'];
				}
			}
			if ($address !== '') {
				$targets[$name] = $address;
				if ($kind === 'email') $mailChannels[] = $name;
			}
		}
		$record = $this->settings->get(self::GROUP, $this->key($user, $template), []);
		$selected = $record['channels'] ?? $defaults;
		if (!is_array($selected)) {
			throw new RuntimeException('Invalid personal selection.');
		}
		return ['targets' => $targets, 'mail' => $mailChannels, 'defaults' => $defaults, 'custom' => array_key_exists('channels', $record),
			'selected' => $selected];
	}

	public function rows(): array {
		$user = $this->current(MynotificationsSettingsTab::getName());
		$rows = [];
		foreach ($this->templates->listAll() as $template) {
			if (!$template->isEnabled() || $template->getScopeType() !== 'global') continue;
			$options = $this->options($user, $template);
			$channels = array_keys($options['targets']);
			$rows[] = ['id' => $template->getId(), 'name' => $template->getTypeName(), 'label' => $template->getLabel(),
				'channels' => $channels, 'mail' => $options['mail'], 'custom' => $options['custom'],
				'selected' => $options['custom'] ? $options['selected'] : array_values(array_intersect($options['selected'], $channels)),
				'defaults' => array_values(array_intersect($options['defaults'], $channels))];
		}
		return $rows;
	}

	public function save(string $id, ?array $selection): void {
		$user = $this->current(MynotificationsSettingsTab::getName());
		$template = $this->templates->getById($id);
		if (!$template || !$template->isEnabled() || $template->getScopeType() !== 'global') {
			throw new RuntimeException('Unavailable message type.');
		}
		$key = $this->key($user, $template);
		if ($selection === null) {
			$this->settings->remove(self::GROUP, $key);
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
			$this->settings->set(self::GROUP, $key, ['channels' => array_values(array_unique($selection))]);
		}
		$this->settings->save();
	}

	public function destinations(User $user, Message $message, bool $requireAvailable = true): array {
		$template = $this->templates->getByType($message->getTypeName());
		if (!$template || !$template->isEnabled()) throw new RuntimeException('Unavailable template.');
		$options = $this->options($user, $template);
		$targets = array_intersect_key($options['targets'], array_flip($options['selected']));
		if ($requireAvailable && !$targets && !($options['custom'] && $options['selected'] === [])) {
			throw new RuntimeException('No selected destination is available.');
		}
		return $targets;
	}

	public function stillAllowed(Message $message, string $transport): bool {
		$metadata = $message->getMetadata();
		if (!isset($metadata['notification_user'])) return $transport !== 'inapp';
		$identity = $metadata['notification_user'];
		$user = $this->recipient($identity['id'], $identity['login']);
		$recipients = $message->getRecipients();
		return hash_equals($this->owner($user), $identity['owner']) && count($recipients) === 1
			&& ($this->destinations($user, $message, false)[$transport] ?? null) === $recipients[0]->getAddress();
	}
}
