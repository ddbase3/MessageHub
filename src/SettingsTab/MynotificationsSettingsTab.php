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

namespace Base3\MessageHub\SettingsTab;

use Base3\UiFoundation\Settings\AbstractFeatureSettingsTab;

/**
 * Separate feature and permission for a signed-in user's own records.
 */
final class MynotificationsSettingsTab extends AbstractFeatureSettingsTab {

	public function getParentTabName(): ?string { return MessagingSettingsTab::getName(); }
	public function getDisplayName(): ?string { return 'mynotificationsdisplay'; }
	public function getOrder(): int { return 15; }
}
