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

namespace Base3\MessageHub\Repository;

use Base3\MessageHub\Service\MessageConfiguration;
use Base3\MessagingFoundation\Api\IMessageTemplateRepository;
use Base3\MessagingFoundation\Dto\MessageTemplate;

final class SettingsMessageTemplateRepository implements IMessageTemplateRepository {

	public function __construct(private readonly MessageConfiguration $configuration) {}

	public function save(MessageTemplate $template): void {
		$this->configuration->saveTemplate($template);
	}

	public function getByType(
		string $typeName,
		string $scopeType = 'global',
		string $scopeId = ''
	): ?MessageTemplate {
		foreach ($this->listAll() as $template) {
			if ($template->getTypeName() === $typeName && $template->getScopeType() === $scopeType && $template->getScopeId() === $scopeId) {
				return $template;
			}
		}
		return null;
	}

	public function listAll(): array {
		return array_values(array_map($this->fromRow(...), $this->configuration->templates()));
	}

	public function getById(string $id): ?MessageTemplate {
		$row = $this->configuration->templates()[$id] ?? null;
		return $row ? $this->fromRow($row) : null;
	}

	public function delete(string $id): void {
		$this->configuration->deleteTemplate($id);
	}

	public function page(array $request): array {
		return $this->configuration->page(
			array_map(
				$this->rowForAdmin(...),
				$this->configuration->templates()
			),
			$request
		);
	}

	private function fromRow(array $row): MessageTemplate {
		return new MessageTemplate(
			(string)$row['id'],
			(string)$row['type_name'],
			(string)$row['label'],
			(string)($row['description'] ?? ''),
			(string)($row['scope_type'] ?? 'global'),
			(string)($row['scope_id'] ?? ''),
			(string)($row['default_transport'] ?? ''),
			((int)($row['enabled'] ?? 0)) === 1,
			$row['allowed_transports'] ?? [],
			$row['default_transports'] ?? []
		);
	}

	private function rowForAdmin(array $row): array {
		return [
			'id' => (string)$row['id'],
			'fixed' => (bool)$row['fixed'],
			'allowed_transports' => $row['allowed_transports'] ?? [],
			'default_transports' => $row['default_transports'] ?? [],
			'defaults' => $row['defaults'] ?? null,
			'languages' => $row['languages'] ?? '',
			'placeholders' => $row['placeholders'] ?? [],
			'parameters' => implode(', ', array_column($row['placeholders'] ?? [], 'name')),
			'type_name' => (string)$row['type_name'],
			'label' => (string)$row['label'],
			'description' => (string)($row['description'] ?? ''),
			'scope_type' => (string)($row['scope_type'] ?? 'global'),
			'scope_id' => (string)($row['scope_id'] ?? ''),
			'default_transport' => (string)($row['default_transport'] ?? ''),
			'enabled' => (int)($row['enabled'] ?? 0),
			'enabled_label' => ((int)($row['enabled'] ?? 0)) === 1 ? 'Enabled' : 'Disabled',
			'created_at' => (string)($row['created_at'] ?? ''),
			'updated_at' => (string)($row['updated_at'] ?? '')
		];
	}
}
