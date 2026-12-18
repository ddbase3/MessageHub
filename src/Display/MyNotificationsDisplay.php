<?php declare(strict_types=1);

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
