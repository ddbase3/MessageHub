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

namespace Base3\MessageHub\Display;

use Base3\UiFoundation\Api\IAudienceUserSearchScope;

final class MailingAudienceUserSearchScope implements IAudienceUserSearchScope {
	public static function getName(): string { return 'mailingaudienceusersearchscope'; }
	public function getFeature(): string { return \Base3\MessageHub\SettingsTab\MessagemailingadminSettingsTab::getName(); }
	public function getCsrfKey(): string { return 'messagehub.mailings.csrf'; }
}
