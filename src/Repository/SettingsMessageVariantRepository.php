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
use Base3\MessagingFoundation\Api\IMessageVariantRepository;
use Base3\MessagingFoundation\Dto\MessageVariant;

final class SettingsMessageVariantRepository implements IMessageVariantRepository {

	public function __construct(private readonly MessageConfiguration $configuration) {}

	public function save(MessageVariant $variant): void {
		$this->configuration->saveVariant($variant);
	}

	public function getForTemplate(string $templateId, string $language): ?MessageVariant {
		foreach ($this->listByTemplate($templateId) as $variant) {
			if ($variant->isEnabled() && $variant->getLanguage() === strtolower(trim($language))) {
				return $variant;
			}
		}
		return null;
	}

	public function getFallbackForTemplate(string $templateId): ?MessageVariant {
		foreach ($this->listByTemplate($templateId) as $variant) {
			if ($variant->isEnabled() && $variant->isFallback()) {
				return $variant;
			}
		}
		return null;
	}

	public function listByTemplate(string $templateId): array {
		$result = [];
		foreach ($this->configuration->variants() as $row) {
			if ($row['template_id'] === $templateId) {
				$result[$row['language']] = $this->fromRow($row);
			}
		}
		ksort($result);
		return array_values($result);
	}

	public function getById(string $id): ?MessageVariant {
		$row = $this->configuration->variants()[$id] ?? null;
		return $row ? $this->fromRow($row) : null;
	}

	public function delete(string $id): void {
		$this->configuration->deleteVariant($id);
	}

	public function page(array $request): array {
		return $this->configuration->page(
			array_map(
				$this->rowForAdmin(...),
				$this->configuration->variants()
			),
			$request
		);
	}

	private function fromRow(array $row): MessageVariant {
		return new MessageVariant(
			(string)$row['id'],
			(string)$row['template_id'],
			(string)$row['language'],
			(string)$row['subject'],
			(string)$row['body_text'],
			(string)($row['body_html'] ?? ''),
			((int)($row['enabled'] ?? 0)) === 1,
			((int)($row['fallback_flag'] ?? 0)) === 1
		);
	}

	private function rowForAdmin(array $row): array {
		$bodyText = (string)($row['body_text'] ?? '');
		$bodyHtml = (string)($row['body_html'] ?? '');

		return [
			'id' => (string)$row['id'],
			'fixed' => (bool)$row['fixed'],
			'defaults' => $row['defaults'] ?? null,
			'template_id' => (string)$row['template_id'],
			'type_name' => (string)($row['type_name'] ?? ''),
			'template_label' => (string)($row['template_label'] ?? ''),
			'language' => (string)$row['language'],
			'subject' => (string)$row['subject'],
			'body_text' => $bodyText,
			'body_html' => $bodyHtml,
			'body_text_preview' => $this->createBodyPreview($bodyText, $bodyHtml),
			'fallback' => (int)($row['fallback_flag'] ?? 0),
			'fallback_label' => ((int)($row['fallback_flag'] ?? 0)) === 1 ? 'Fallback' : '',
			'enabled' => (int)($row['enabled'] ?? 0),
			'enabled_label' => ((int)($row['enabled'] ?? 0)) === 1 ? 'Enabled' : 'Disabled',
			'created_at' => (string)($row['created_at'] ?? ''),
			'updated_at' => (string)($row['updated_at'] ?? '')
		];
	}

	private function createBodyPreview(string $bodyText, string $bodyHtml): string {
		$htmlPreview = trim($bodyHtml) !== '' ? $this->htmlToPreviewText($bodyHtml) : '';
		$preview = trim($htmlPreview) !== '' ? $htmlPreview : $bodyText;
		$preview = preg_replace('/\s+/u', ' ', trim($preview)) ?? trim($preview);

		return function_exists('mb_substr') ? mb_substr($preview, 0, 240) : substr($preview, 0, 240);
	}

	private function htmlToPreviewText(string $html): string {
		$html = preg_replace('#<(script|style)\b[^>]*>.*?</\1>#is', ' ', $html) ?? $html;
		$html = preg_replace('#<(br|hr)\b[^>]*>|</(p|div|li|tr|h[1-6])>#i', ' ', $html) ?? $html;

		return html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
	}
}
