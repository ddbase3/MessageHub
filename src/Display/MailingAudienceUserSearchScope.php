<?php declare(strict_types=1);

namespace Base3\MessageHub\Display;

use Base3\UiFoundation\Api\IAudienceUserSearchScope;

final class MailingAudienceUserSearchScope implements IAudienceUserSearchScope {
	public static function getName(): string { return 'mailingaudienceusersearchscope'; }
	public function getFeature(): string { return \Base3\MessageHub\SettingsTab\MessagemailingadminSettingsTab::getName(); }
	public function getCsrfKey(): string { return 'messagehub.mailings.csrf'; }
}
