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

use Base3\CoreFoundation\Api\IAssetResolver;
use Base3\CoreFoundation\Api\IMvcView;
use Base3\CoreFoundation\Api\IRequest;
use Base3\CoreFoundation\LinkTarget\Api\ILinkTargetService;
use Base3\CoreFoundation\Session\Api\ISession;
use Base3\MessageHub\Repository\DatabaseMessageInbox;
use Base3\MessageHub\Service\NotificationPreferences;
use Throwable;

trait PersonalDisplayTrait {

	use MessageGridTrait;

	public function __construct(
		private readonly \Base3\CoreFoundation\Api\IClassMap $classMap,
		private readonly IRequest $request,
		private readonly IMvcView $view,
		private readonly IAssetResolver $assets,
		private readonly ILinkTargetService $links,
		private readonly ISession $session,
		private readonly NotificationPreferences $preferences,
		private readonly DatabaseMessageInbox $inbox
	) {}

	public function setData($data): void {}

	public function getOutput(string $out = 'html', bool $final = false): string {
		if (!headers_sent()) header('Cache-Control: private, no-store');
		try {
			$user = $this->preferences->current(self::FEATURE::getName());
			$key = 'messagehub.' . self::getName() . '.' . $this->preferences->owner($user);
			$token = $this->session->get($key, '');
		} catch (Throwable) {
			http_response_code(403);
			return '';
		}
		if ($out === 'json') {
			try {
				if ($this->request->server('REQUEST_METHOD', '') === 'POST') {
					$data = $this->request->getJsonBody();
					if (!is_string($token) || strlen($token) !== 64 || !is_string($data['csrf'] ?? null)
						|| !hash_equals($token, $data['csrf'])) {
						http_response_code(403);
						return $this->json(['ok' => false], $final);
					}
					return $this->json(
						($data['mode'] ?? '') === 'export' ? $this->exportRecords($data) : $this->action($data),
						$final
					);
				}
				$data = $this->request->allGet();
				$data['sort'] = [['key' => $data['sort'] ?? '', 'dir' => $data['direction'] ?? 'asc']];
				$request = $this->normalizeListRequest($data);
				return $this->json($this->listPage($request), $final);
			} catch (Throwable) {
				http_response_code(400);
				return $this->json(['ok' => false], $final);
			}
		}
		if (!is_string($token) || strlen($token) !== 64) {
			$token = bin2hex(random_bytes(32));
			$this->session->set($key, $token);
		}
		$this->view->setPath(dirname(__DIR__, 2));
		$this->view->loadBricks('Display');
		$this->configureExport();
		$this->view->setTemplate('Display/' . self::TEMPLATE . '.php');
		$this->view->assign(
			'translations',
			array_merge(
				$this->view->getBricks('messagehub_common'),
				$this->view->getBricks(self::getName())
			)
		);
		$this->view->assign('grid_strings', $this->view->getBricks('clientstack_modulargrid'));
		$this->view->assign('dialog_strings', $this->view->getBricks('clientstack_modulardialog'));
		$this->view->assign('csrf', $token);
		$this->view->assign('service', $this->links->getLink(['name' => self::getName(), 'out' => 'json']));
		$this->view->assign('resolve', fn($src) => $this->assets->resolve((string)$src));
		return $this->view->loadTemplate();
	}
}
