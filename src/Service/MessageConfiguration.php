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
use Base3\MessagingFoundation\Api\IMessageTypeDefinition;
use Base3\MessagingFoundation\Dto\MessageTemplate;
use Base3\MessagingFoundation\Dto\MessageVariant;
use LogicException;

/**
 * One SettingsStore record per template, including its locale overrides. Reads never write.
 */
final class MessageConfiguration {

	private const GROUP = 'messaging_templates';

	public function __construct(
		private readonly IClassMap $classes,
		private readonly ISettingsStore $store,
		private readonly FixedSettingsDefinitionAvailability $availability
	) {}

	public function page(array $rows, array $request): array {
		$search = trim((string)($request['search'] ?? ''));
		$template = trim((string)($request['template_id'] ?? ''));
		$limit = max(1, min(250, (int)($request['pageSize'] ?? 50)));
		$offset = (max(1, (int)($request['page'] ?? 1)) - 1) * $limit;
		$filtered = [];
		foreach ($rows as $row) {
			if ($template !== '' && ($row['template_id'] ?? '') !== $template) {
				continue;
			}
			if ($search === '' || stripos(
				implode(
					' ',
					array_filter(
						$row,
						'is_scalar'
					)
				),
				$search
			) !== false) {
				$filtered[] = $row;
			}
		}
		return ['total' => count($filtered), 'rows' => array_slice($filtered, $offset, $limit)];
	}

	private function definitions(): array {
		$definitions = [];
		foreach ($this->classes->getInstancesByInterface(IMessageTypeDefinition::class) as $definition) {
			if (!$definition instanceof IMessageTypeDefinition) {
				throw new LogicException('Invalid message definition.');
			}
			$id = $definition::getId();
			$this->validateId($id);
			if (isset($definitions[$id]) || trim($definition->getLabel()) === '') {
				throw new LogicException('Duplicate or invalid message definition: ' . $id);
			}
			$definitions[$id] = $definition;
		}
		return $definitions;
	}

	private function validateId(string $id): void {
		if (!preg_match('/^[a-z0-9._-]{1,160}$/D', $id)) {
			throw new LogicException('Invalid message identity.');
		}
	}

	private function locale(string $language): string {
		$language = strtolower(trim($language));
		if (!preg_match('/^[a-z]{2,3}(?:[-_][a-z0-9]{2,8})*$/D', $language) || strlen($language) > 12) {
			throw new LogicException('Invalid message locale.');
		}
		return $language;
	}

	public function templates(): array {
		$definitions = $this->definitions();
		$stored = $this->store->getGroup(self::GROUP);
		$rows = [];
		foreach ($definitions as $id => $def) {
			if (!$this->availability->isAvailable($def)) {
				continue;
			}
			$settings = $stored[$id] ?? [];
			if (isset($settings['manual'])) {
				throw new LogicException('Manual template conflicts with definition: ' . $id);
			}
			$languages = array_keys($def->getDefaultVariants());
			sort($languages, SORT_STRING);
			$rows[$id] = array_replace(
				$def->getDefaultSettings(),
				array_intersect_key(
					$settings['fields'] ?? [],
					[
						'enabled' => true,
						'default_transport' => true,
						'allowed_transports' => true,
						'default_transports' => true
					]
				),
				[
					'id' => $id,
					'type_name' => $id,
					'label' => $def->getLabel(),
					'description' => $def->getDescription(),
					'scope_type' => 'global',
					'scope_id' => '',
					'fixed' => true,
					'defaults' => $def->getDefaultSettings(),
					'languages' => implode(
						', ',
						$languages
					),
					'placeholders' => $def->getPlaceholders()
				]
			);
		}
		foreach ($stored as $id => $record) {
			if (!isset($record['manual']) || isset($definitions[$id])) {
				continue;
			}
			$row = $record['manual'];
			if (isset($definitions[$row['type_name']])) {
				continue;
			}
			$rows[$id] = $row;
		}
		ksort($rows);
		return $rows;
	}

	public function summaries(): array {
		$rows = [];
		foreach ($this->templates() as $id => $template) {
			if ($template['fixed']) {
				$rows[] = [
					'name' => $id,
					'label' => $template['label'],
					'description' => $template['description'],
					'placeholders' => $template['placeholders'],
					'languages' => $template['languages']
				];
			}
		}
		return $rows;
	}

	private function write(string $id, array $data): void {
		$data = array_filter($data, static fn($value) => $value !== []);
		if ($data === []) {
			$this->store->remove(self::GROUP, $id);
		} else {
			$this->store->set(self::GROUP, $id, $data);
		}
		$this->store->save();
	}

	public function saveTemplate(MessageTemplate $template): void {
		$id = $template->getId();
		$this->validateId($id);
		$type = $template->getTypeName();
		$this->validateId($type);
		$definitions = $this->definitions();
		$def = $definitions[$id] ?? null;
		$record = $this->store->get(self::GROUP, $id, []);
		$fields = [
			'enabled' => $template->isEnabled(),
			'default_transport' => $template->getDefaultTransport()
		];
		$allowed = $template->getAllowedTransports();
		$defaults = $template->getDefaultTransports();
		foreach (array_merge($allowed, $defaults) as $transport) {
			$this->validateId($transport);
		}
		if ($allowed && !$defaults) {
			throw new LogicException('A personal delivery policy requires a default channel.');
		}
		if (array_diff($defaults, $allowed)) {
			throw new LogicException('Default channel is not allowed.');
		}
		$fields['allowed_transports'] = array_values(array_unique($allowed));
		$fields['default_transports'] = array_values(array_unique($defaults));
		if ($def) {
			if (!$this->availability->isAvailable($def) || $type !== $id || $template->getLabel() !== $def->getLabel()
				|| $template->getDescription() !== $def->getDescription() || $template->getScopeType() !== 'global'
				|| $template->getScopeId() !== '' || isset($record['manual'])) {
				throw new LogicException('Protected message identity.');
			}
			$defaults = $def->getDefaultSettings() + ['allowed_transports'=>[], 'default_transports'=>[]];
			$record['fields'] = array_filter(
				$fields,
				static fn(
					$v,
					$k
				) => ($defaults[$k] ?? null) !== $v,
				ARRAY_FILTER_USE_BOTH
			);
		} else {
			if (isset($definitions[$type]) || ($record !== [] && !isset($record['manual']))) {
				throw new LogicException('Reserved message identity.');
			}
			foreach ($this->templates() as $row) {
				if ($row['id'] !== $id && $row['type_name'] === $type && $row['scope_type'] === $template->getScopeType()
					&& $row['scope_id'] === $template->getScopeId()) {
					throw new LogicException('Duplicate message type.');
				}
			}
			$record['manual'] = $fields + [
				'id' => $id,
				'type_name' => $type,
				'label' => $template->getLabel(),
				'description' => $template->getDescription(),
				'scope_type' => $template->getScopeType(),
				'scope_id' => $template->getScopeId(),
				'fixed' => false
			];
		}
		$this->write($id, $record);
	}

	public function deleteTemplate(string $id): void {
		if (($this->templates()[$id]['fixed'] ?? true) !== false) {
			throw new LogicException('Cannot delete this template.');
		}
		$this->write($id, []);
	}

	public function variants(): array {
		$defs = $this->definitions();
		$stored = $this->store->getGroup(self::GROUP);
		$rows = [];
		foreach ($this->templates() as $id => $template) {
			$defaults = isset($defs[$id]) ? $defs[$id]->getDefaultVariants() : [];
			$record = $stored[$id] ?? [];
			$base = array_keys(array_filter($defaults, static fn($v) => $v['fallback_flag']));
			if (isset($defs[$id]) && count($base) !== 1) {
				throw new LogicException('A fixed template requires one default locale.');
			}
			$fallback = $record['fallback'] ?? ($base[0] ?? '');
			foreach ($defaults + ($record['variants'] ?? []) as $lang => $_) {
				if ($lang !== $this->locale($lang)) {
					throw new LogicException('Invalid fixed locale.');
				}
				$fixed = isset($defaults[$lang]);
				$patch = $record['variants'][$lang] ?? [];
				if (!$fixed && !isset($patch['id'])) {
					continue;
				}
				$key = $fixed ? 'fixed_' . hash('sha256', $id . '/' . $lang) : $patch['id'];
				if (isset($rows[$key])) {
					throw new LogicException('Duplicate message variant.');
				}
				$rows[$key] = [
					'id' => $key,
					'language' => $lang,
					'template_id' => $id,
					'fixed' => $fixed,
					'defaults' => $defaults[$lang] ?? null,
					'fallback_flag' => $lang === $fallback,
					'type_name' => $template['type_name'],
					'template_label' => $template['label']
				]
					+ $patch + ($defaults[$lang] ?? []) + ['enabled' => true];
			}
		}
		return $rows;
	}

	public function saveVariant(MessageVariant $variant): void {
		$id = $variant->getTemplateId();
		$key = $variant->getId();
		$this->validateId($key);
		$lang = $this->locale($variant->getLanguage());
		$rows = $this->variants();
		$old = $rows[$key] ?? null;
		if (!isset($this->templates()[$id]) || ($old && $old['template_id'] !== $id)
			|| (($old['fixed'] ?? false) && $old['language'] !== $lang)
			|| (!$old && str_starts_with(
				$key,
				'fixed_'
			)) || ($variant->isFallback() && !$variant->isEnabled())) {
			throw new LogicException('Invalid variant identity or default.');
		}
		foreach ($rows as $row) {
			if ($row['template_id'] === $id && $row['language'] === $lang && $row['id'] !== $key) {
				throw new LogicException('Duplicate message locale.');
			}
		}
		$def = $this->definitions()[$id] ?? null;
		$defaults = $def?->getDefaultVariants() ?? [];
		$record = $this->store->get(self::GROUP, $id, []);
		if ($old) {
			unset($record['variants'][$old['language']]);
		}
		$fields = [
			'subject' => $variant->getSubject(),
			'body_text' => $variant->getBodyText(),
			'body_html' => $variant->getBodyHtml(),
			'enabled' => $variant->isEnabled()
		];
		if (isset($defaults[$lang])) {
			$fields = array_diff_assoc($fields, $defaults[$lang] + ['enabled' => true]);
		} else {
			$fields['id'] = $key;
		}
		if ($fields !== []) {
			$record['variants'][$lang] = $fields;
		}
		if ($variant->isFallback()) {
			$record['fallback'] = $lang;
			if ($defaults[$lang]['fallback_flag'] ?? false) {
				unset($record['fallback']);
			}
		} elseif ($old['fallback_flag'] ?? false) {
			throw new LogicException('Select another default locale first.');
		}
		$this->write($id, $record);
	}

	public function deleteVariant(string $key): void {
		$row = $this->variants()[$key] ?? null;
		if (!$row || $row['fixed'] || $row['fallback_flag']) {
			throw new LogicException('Cannot delete fixed or default locale.');
		}
		$id = $row['template_id'];
		$record = $this->store->get(self::GROUP, $id, []);
		unset($record['variants'][$row['language']]);
		$this->write($id, $record);
	}

	/**
	 * Preflight the complete import. A retry may only encounter identical target records.
	 */
	public function importLegacy(array $templates, array $variants): void {
		$definitions = $this->definitions();
		$records = [];
		$ids = [];
		$seen = [];
		$fallbacks = [];
		foreach ($templates as $old) {
			$type = $old['type_name'];
			$def = $definitions[$type] ?? null;
			$id = $def ? $type : $old['id'];
			$this->validateId($id);
			if (isset($records[$id]) || isset($ids[$old['id']]) || (!$def && isset($definitions[$id]))
				|| ($def && ($old['scope_type'] !== 'global' || $old['scope_id'] !== ''))) {
				throw new LogicException('Ambiguous legacy template. No import performed.');
			}
			$ids[$old['id']] = $id;
			$fields = [
				'enabled' => (bool)$old['enabled'],
				'default_transport' => $old['default_transport']
			];
			if ($def) {
				$diff = array_filter(
					$fields,
					static fn(
						$v,
						$k
					) => ($def->getDefaultSettings()[$k] ?? null) !== $v,
					ARRAY_FILTER_USE_BOTH
				);
				$records[$id] = $diff ? ['fields' => $diff] : [];
			} else {
				$records[$id] = [
					'manual' => $fields + ['fixed' => false] + array_intersect_key(
						$old,
						array_flip(
							[
								'id',
								'type_name',
								'label',
								'description',
								'scope_type',
								'scope_id',
								'created_at',
								'updated_at'
							]
						)
					)
				];
			}
		}
		foreach ($variants as $old) {
			$id = $ids[$old['template_id']] ?? null;
			$lang = $this->locale($old['language']);
			if ($id === null || isset($seen[$id][$lang])) {
				throw new LogicException('Orphan or duplicate legacy locale.');
			}
			$seen[$id][$lang] = true;
			$defaults = isset($definitions[$id]) ? $definitions[$id]->getDefaultVariants() : [];
			$fields = [
				'enabled' => (bool)$old['enabled'],
				'subject' => $old['subject'],
				'body_text' => $old['body_text'],
				'body_html' => $old['body_html'] ?? ''
			];
			if (!empty($old['fallback_flag'])) {
				if (!$fields['enabled'] || isset($fallbacks[$id])) {
					throw new LogicException('Invalid legacy fallback.');
				}
				$fallbacks[$id] = $lang;
				if (empty($defaults[$lang]['fallback_flag'])) {
					$records[$id]['fallback'] = $lang;
				}
			}
			if (isset($defaults[$lang])) {
				$fields = array_diff_assoc($fields, $defaults[$lang] + ['enabled' => true]);
			} else {
				$fields['id'] = $old['id'];
			}
			if ($fields) {
				$records[$id]['variants'][$lang] = $fields;
			}
		}
		$existing = $this->store->getGroup(self::GROUP);
		foreach ($records as $id => $row) {
			if (array_key_exists($id, $existing) && $existing[$id] != $row) {
				throw new LogicException('Conflicting message settings: ' . $id);
			}
		}
		$writes = array_filter(array_diff_key($records, $existing));
		foreach ($writes as $id => $row) {
			$this->store->set(self::GROUP, (string)$id, $row);
		}
		if ($writes) {
			$this->store->save();
		}
	}
}
