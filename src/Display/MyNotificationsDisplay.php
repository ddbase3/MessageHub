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

use Base3\CoreFoundation\Api\IDisplay;
use Base3\MessageHub\SettingsTab\MynotificationsSettingsTab;

final class MyNotificationsDisplay implements IDisplay {

	use PersonalDisplayTrait;

	private const FEATURE = MynotificationsSettingsTab::class;
	private const TEMPLATE = 'MyNotificationsDisplay';

	private const EXPORT_FIELDS = ['id', 'name', 'label', 'channels', 'selected', 'defaults', 'custom'];

	public static function getName(): string { return 'mynotificationsdisplay'; }

	private function listPage(array $request): array {
		return $this->pageResponse($this->listPageFromRows($this->preferences->rows(), $request), $request);
	}

	private function action(array $data): array {
		$channels = match ($data['mode'] ?? '') {
			'reset' => null,
			'save' => is_array($data['channels'] ?? null) && array_is_list($data['channels'])
				? $data['channels'] : throw new \InvalidArgumentException()
		};
		$this->preferences->save((string)($data['id'] ?? ''), $channels);
		return ['ok' => true];
	}
}
