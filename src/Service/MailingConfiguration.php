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

use Base3\CoreFoundation\Api\IClassMap;
use Base3\CoreFoundation\Settings\Api\ISettingsStore;
use Base3\CoreFoundation\Settings\FixedSettingsDefinitionAvailability;
use Base3\CoreFoundation\Usermanager\Api\IAudienceCatalog;
use Base3\CoreFoundation\Util\Schema\JsonSchemaValidator;
use Base3\CoreFoundation\Worker\Policy\JobExecutionPolicyResolver;
use Base3\MessagingFoundation\Api\IMailingDefinition;
use InvalidArgumentException;

/**
 * Owns editable mailing settings only; message configuration remains in MessageConfiguration.
 */
final class MailingConfiguration {
	public const GROUP = 'messaging_mailings';

	public function __construct(
		private readonly IClassMap $classes,
		private readonly ISettingsStore $settings,
		private readonly FixedSettingsDefinitionAvailability $availability,
		private readonly IAudienceCatalog $audiences
	) {}

	/**
	 * @return array<string,IMailingDefinition> Available code-owned definitions; never persists.
	 */
	public function definitions(): array {
		$items = [];
		foreach ($this->classes->getInstancesByInterface(IMailingDefinition::class) as $definition) {
			if (!$definition instanceof IMailingDefinition) throw new InvalidArgumentException('Invalid mailing definition.');
			$id = $definition::getId();
			if (!preg_match(
				'/^[a-z0-9._-]{1,160}$/D',
				$id
			) || isset($items[$id])) throw new InvalidArgumentException('Invalid or duplicate mailing ID.');
			$items[$id] = $definition;
		}
		return array_filter(
			$items,
			fn(IMailingDefinition $item): bool => $this->availability->isAvailable($item)
		);
	}

	public function definition(string $id): IMailingDefinition {
		return $this->definitions()[$id] ?? throw new InvalidArgumentException('Unknown mailing.');
	}

	public function policyOptions(): array {
		return (new JobExecutionPolicyResolver($this->classes))->options();
	}

	public function effective(IMailingDefinition $definition): array {
		$stored = $this->settings->get(self::GROUP, $definition::getId(), []);
		$effective = array_replace(
			[
				'enabled' => false,
				'audience' => [],
				'policy' => $definition->getDefaultPolicy(),
				'configuration' => $definition->getDefaultConfiguration()
			],
			$stored
		);
		if (is_array($effective['configuration'])) {
			$effective['configuration'] = array_replace(
				$definition->getDefaultConfiguration(),
				$effective['configuration']
			);
		}
		return $this->validate($definition, $effective);
	}

	/**
	 * Validate persisted or submitted data with the single shared validators; no mutation.
	 */
	public function validate(IMailingDefinition $definition, array $value): array {
		if (!is_bool($value['enabled'] ?? null) || !is_array($value['audience'] ?? null)
			|| !is_array($value['policy'] ?? null) || !is_array($value['configuration'] ?? null)) throw new InvalidArgumentException('Invalid mailing settings.');
		$this->audiences->validateAudience($value['audience']);
		$config = array_replace($definition->getDefaultConfiguration(), $value['configuration']);
		$schema = $definition->getConfigurationSchema();
		if ($schema === [] ? $config !== [] : !(new JsonSchemaValidator())->validate(
			(object)$config,
			$schema
		)['valid']) {
			throw new InvalidArgumentException('Invalid mailing configuration.');
		}
		(new JobExecutionPolicyResolver($this->classes))->isolated($value['policy'], $definition::getId());
		return [
			'enabled' => $value['enabled'],
			'audience' => $value['audience'],
			'policy' => $value['policy'],
			'configuration' => $config
		];
	}

	public function save(string $id, array $value): void {
		$definition = $this->definition($id);
		$this->settings->set(self::GROUP, $id, $this->validate($definition, $value));
		$this->settings->save();
	}

	/**
	 * @return list<string> Stored mailings explicitly referencing the native user ID.
	 */
	public function referencesForUser(string $id): array {
		$matches = [];
		foreach ($this->settings->getGroup(self::GROUP) as $key=>$settings) {
			if ($this->references($settings['audience'] ?? [], $id)) $matches[] = (string)$key;
		}
		return $matches;
	}

	private function references(array $expression, string $id): bool {
		if (($expression['criterion'] ?? '') === 'base3useridcriterion') {
			return in_array($id, array_map('strval',$expression['config']['user_ids'] ?? []),true);
		}
		foreach (['any','all'] as $operator) {
			foreach ($expression[$operator] ?? [] as $child) if ($this->references($child,$id)) return true;
		}
		return isset($expression['not']) && $this->references($expression['not'],$id);
	}

	/**
	 * Remove direct user assignments without widening a negated or conjunctive audience.
	 */
	public function eraseUserReferences(string $id): void {
		foreach ($this->referencesForUser($id) as $key) {
			$settings = $this->settings->get(self::GROUP,$key);
			$settings['enabled'] = false;
			$settings['audience'] = [];
			$this->settings->set(self::GROUP,$key,$settings);
		}
		$this->settings->save();
	}

	public function policy(
		IMailingDefinition $definition,
		array $settings
	): \Base3\CoreFoundation\Worker\Api\IJobExecutionPolicy {
		$resolver = new JobExecutionPolicyResolver($this->classes);
		$isolated = $resolver->isolated($settings['policy'], $definition::getId());
		return $resolver->resolve($isolated) ?? throw new InvalidArgumentException('Unavailable policy.');
	}
}
