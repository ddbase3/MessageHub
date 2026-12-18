<?php declare(strict_types=1);

namespace Base3\MessageHub\SettingsTab;

use Base3\UiFoundation\Settings\AbstractFeatureSettingsTab;

/** Separate feature and permission for a signed-in user's own records. */
final class MessengerSettingsTab extends AbstractFeatureSettingsTab {

	public function getParentTabName(): ?string { return MessagingSettingsTab::getName(); }
	public function getDisplayName(): ?string { return 'messengerdisplay'; }
	public function getOrder(): int { return 116; }
}
