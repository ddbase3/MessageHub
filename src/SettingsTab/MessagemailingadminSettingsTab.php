<?php declare(strict_types=1);

namespace Base3\MessageHub\SettingsTab;

use Base3\UiFoundation\Settings\AbstractFeatureSettingsTab;

final class MessagemailingadminSettingsTab extends AbstractFeatureSettingsTab {
	public function getParentTabName(): ?string { return 'messagingsettingstab'; }
	public function getDisplayName(): ?string { return 'messagemailingadmindisplay'; }
	public function getOrder(): int { return 17; }
}
