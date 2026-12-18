<?php declare(strict_types=1);

namespace Base3\MessageHub\Display;

use Base3\CoreFoundation\Api\IDisplay;
use Base3\MessageHub\SettingsTab\MessengerSettingsTab;

final class MessengerDisplay implements IDisplay {

	use PersonalDisplayTrait;

	private const FEATURE = MessengerSettingsTab::class;
	private const TEMPLATE = 'MessengerDisplay';

	private const EXPORT_FIELDS = ['id', 'subject', 'type_name', 'received_at', 'read_at', 'archived'];

	public static function getName(): string { return 'messengerdisplay'; }

	private function listPage(array $request): array {
		return $this->pageResponse($this->inbox->page($request), $request) + ['unread' => $this->inbox->unread()];
	}

	private function action(array $data): array {
		$id = (string)($data['id'] ?? '');
		$mode = (string)($data['mode'] ?? '');
		if ($mode === 'open') {
			$row = $this->inbox->detail($id);
			$this->inbox->change('read', $id);
			return ['ok' => true, 'message' => $row];
		}
		$this->inbox->change($mode, $id);
		return ['ok' => true];
	}
}
