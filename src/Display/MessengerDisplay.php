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
use Base3\MessageHub\SettingsTab\MessengerSettingsTab;

final class MessengerDisplay implements IDisplay {

	use PersonalDisplayTrait;

	private const FEATURE = MessengerSettingsTab::class;
	private const TEMPLATE = 'MessengerDisplay';

	private const EXPORT_FIELDS = ['id', 'subject', 'type_name', 'received_at', 'read_at', 'archived'];

	public static function getName(): string { return 'messengerdisplay'; }

	private function listPage(array $request): array {
		return $this->pageResponse(
			$this->inbox->page($request),
			$request
		) + ['unread' => $this->inbox->unread()];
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
