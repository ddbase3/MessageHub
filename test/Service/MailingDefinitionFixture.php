<?php declare(strict_types=1);

namespace Base3\MessageHub\Test\Service;

use Base3\MessagingFoundation\Base\AbstractMailingDefinition;

final class MailingDefinitionFixture extends AbstractMailingDefinition {

	public static function getName(): string {
		return 'audiencetestmailing';
	}

	public static function getId(): string {
		return 'audiencetestmailing';
	}

	public function getLabel(): string {
		return 'Test';
	}

	public function getDescription(): string {
		return '';
	}

	public function getDefaultVariants(): array {
		return [];
	}

	public function getPlaceholders(): array {
		return [];
	}

	public function generate(
		array $configuration,
		\Base3\CoreFoundation\Usermanager\User $recipient,
		\Base3\MessagingFoundation\Dto\MailingExecutionContext $context
	): \Base3\MessagingFoundation\Dto\MailingContent {
		return new \Base3\MessagingFoundation\Dto\MailingContent([]);
	}
}
