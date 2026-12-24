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

use Base3\MessagingFoundation\Api\IMessageRenderer;
use Base3\MessagingFoundation\Api\IMessageTemplateRepository;
use Base3\MessagingFoundation\Api\IMessageVariantRepository;
use Base3\MessagingFoundation\Dto\Message;
use Base3\MessagingFoundation\Exception\MessageException;

final class MessageRenderer implements IMessageRenderer {

	public function __construct(
		private readonly IMessageTemplateRepository $templateRepository,
		private readonly IMessageVariantRepository $variantRepository
	) {}

	public function render(
		string $typeName,
		string $language,
		array $context = [],
		string $transportName = ''
	): Message {
		$template = $this->templateRepository->getByType($typeName);

		if($template === null || !$template->isEnabled()) {
			throw new MessageException('Message template not found or disabled: ' . $typeName);
		}

		$requestedLanguage = trim($language);
		$variant = $this->variantRepository->getForTemplate($template->getId(), $requestedLanguage);
		$fallbackUsed = false;

		if($variant === null) {
			$variant = $this->variantRepository->getFallbackForTemplate($template->getId());
			$fallbackUsed = $variant !== null;
		}

		if($variant === null || !$variant->isEnabled()) {
			throw new MessageException('Message variant and fallback variant not found or disabled for template: ' . $typeName);
		}

		$subject = $this->replacePlaceholders($variant->getSubject(), $context);
		$bodyText = $this->replacePlaceholders($variant->getBodyText(), $context);
		$bodyHtml = $this->replacePlaceholders($variant->getBodyHtml(), $context, true);

		return new Message(
			$typeName,
			$subject,
			$bodyText,
			$bodyHtml,
			[],
			[],
			'',
			'',
			'',
			'',
			[
				'template_id' => $template->getId(),
				'variant_id' => $variant->getId(),
				'language' => $variant->getLanguage(),
				'requested_language' => $requestedLanguage,
				'fallback_used' => $fallbackUsed,
				'transport_name' => $transportName !== '' ? $transportName : $template->getDefaultTransport()
			]
		);
	}

	private function replacePlaceholders(string $text, array $context, bool $html = false): string {
		$values = [];
		foreach ($context as $key => $value) {
			if (is_scalar($value) || $value === null) {
				$values['{{' . $key . '}}'] = $html
					? htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
					: (string)$value;
			}
		}
		return strtr($text, $values);
	}
}
