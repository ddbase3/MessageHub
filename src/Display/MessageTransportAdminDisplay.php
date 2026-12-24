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

use Base3\CoreFoundation\Usermanager\Permission;
use Base3\CoreFoundation\Authorization\Dto\AuthorizationRequest;
use Base3\CoreFoundation\Authorization\Api\IAuthorizationService;
use Base3\CoreFoundation\Api\IAssetResolver;
use Base3\CoreFoundation\Api\IClassMap;
use Base3\CoreFoundation\Api\IDisplay;
use Base3\CoreFoundation\Api\IMvcView;
use Base3\CoreFoundation\Api\IRequest;
use Base3\CoreFoundation\LinkTarget\Api\ILinkTargetService;
use Base3\CoreFoundation\Settings\Api\ISettingsStore;
use Base3\MessagingFoundation\Api\IMessageTransportRegistry;
use Throwable;

final class MessageTransportAdminDisplay implements IDisplay {

	use MessageGridTrait;

	// Inventory fields only. Settings, schema and summaries may contain credentials.
	private const EXPORT_FIELDS = ['name', 'label', 'is_enabled', 'is_default'];

	private function recordIdKey(): string { return 'name'; }

	public function __construct(
		private readonly IClassMap $classMap,
		private readonly IRequest $request,
		private readonly IMvcView $view,
		private readonly IAssetResolver $assetResolver,
		private readonly ILinkTargetService $linkTargetService,
		private readonly IMessageTransportRegistry $transportRegistry,
		private readonly ISettingsStore $settingsStore,
		private readonly IAuthorizationService $settingsAuthorization
	) {}

	public static function getName(): string { return 'messagetransportadmindisplay'; }
	public function setData($data) {}
	public function getHelp(): string {
		$this->view->setPath(dirname(__DIR__, 2));
		$this->view->loadBricks('Display');
		$translations = $this->view->getBricks('message_transport_admin_display');

		return is_array($translations) && trim((string)($translations['help'] ?? '')) !== ''
			? (string)$translations['help']
			: 'Message transport administration.';
	}
	public function getOutput(string $out = 'html', bool $final = false): string {
		if (!$this->settingsAuthorization->decide(
			new AuthorizationRequest(
				$this->settingsAuthorization->getDefaultAuthority(),
				Permission::for('feature', \Base3\MessageHub\SettingsTab\MessagetransportadminSettingsTab::getName())
			)
		)->isAllowed()) {
			http_response_code(403);
			return '';
		}
 return strtolower($out) === 'json' ? $this->handleJson($final) : $this->handleHtml(); }

	private function handleHtml(): string {
		$this->view->setPath(dirname(__DIR__, 2));
		$this->view->loadBricks('Display');
		$commonTranslations = $this->view->getBricks('messagehub_common');
		$commonTranslations = is_array($commonTranslations) ? $commonTranslations : [];
		$translations = $this->view->getBricks('message_transport_admin_display');
		$translations = array_merge($commonTranslations, is_array($translations) ? $translations : []);
		$gridStrings = $this->view->getBricks('clientstack_modulargrid');
		$gridStrings = is_array($gridStrings) ? $gridStrings : [];
		$dialogStrings = $this->view->getBricks('clientstack_modulardialog');
		$dialogStrings = is_array($dialogStrings) ? $dialogStrings : [];
		$schemaTranslations = $this->view->getBricks('message_transport_schema');
		$schemaTranslations = is_array($schemaTranslations) ? $schemaTranslations : [];
		$this->view->setTemplate('Display/MessageTransportAdminDisplay.php');
		$this->configureExport();
		$this->view->assign('translations', $translations);
		$this->view->assign('grid_strings', $gridStrings);
		$this->view->assign('dialog_strings', $dialogStrings);
		$this->view->assign('schema_translations', $schemaTranslations);
		$this->view->assign(
			'service',
			$this->linkTargetService->getLink(
				[
					'name' => self::getName(),
					'out' => 'json'
				]
			)
		);
		$this->view->assign('resolve', fn($src) => $this->assetResolver->resolve((string)$src));
		return $this->view->loadTemplate();
	}

	private function handleJson(bool $final): string {
		try {
			$payload = $this->request->getJsonBody();
			if(!is_array($payload)) { $payload = []; }

			if (($payload['mode'] ?? '') === 'export') {
				if (!headers_sent()) {
					header('Cache-Control: private, no-store');
					header('X-Content-Type-Options: nosniff');
				}
				try {
					return $this->json($this->exportRecords($payload), $final);
				} catch (Throwable) {
					http_response_code(400);
					return $this->json(['ok' => false], $final);
				}
			}

			if(($payload['mode'] ?? '') === 'save-transport') {
				$name = trim((string)($payload['name'] ?? ''));
				$settings = $payload['settings'] ?? [];
				if(!$this->hasTransport($name) || !is_array($settings)) {
					return $this->json(
						[
							'ok' => false,
							'error' => 'Invalid transport settings payload.'
						],
						$final
					);
				}

				$currentSettings = $this->settingsStore->get('messaging_transports', $name, []);
				unset($settings['enabled']);

				if(array_key_exists('enabled', $currentSettings)) {
					$settings['enabled'] = $this->readBool($currentSettings['enabled'], false);
				}

				$this->settingsStore->set('messaging_transports', $name, $settings);
				$this->settingsStore->save();
				return $this->json(['ok' => true, 'mode' => 'save-transport'], $final);
			}

			if(($payload['mode'] ?? '') === 'set-enabled') {
				$name = trim((string)($payload['name'] ?? ''));
				if(!$this->hasTransport($name)) {
					return $this->json(
						[
							'ok' => false,
							'error' => 'Unknown message transport.'
						],
						$final
					);
				}

				$settings = $this->settingsStore->get('messaging_transports', $name, []);
				$settings['enabled'] = $this->readBool($payload['enabled'] ?? false, false);
				$this->settingsStore->set('messaging_transports', $name, $settings);
				$this->settingsStore->save();

				return $this->json(
					[
						'ok' => true,
						'mode' => 'set-enabled',
						'name' => $name,
						'enabled' => $settings['enabled']
					],
					$final
				);
			}

			if(($payload['mode'] ?? '') === 'reset-transport') {
				$name = trim((string)($payload['name'] ?? ''));
				if(!$this->hasTransport($name)) {
					return $this->json(
						[
							'ok' => false,
							'error' => 'Unknown message transport.'
						],
						$final
					);
				}

				$this->settingsStore->remove('messaging_transports', $name);
				$this->settingsStore->save();

				return $this->json(
					[
						'ok' => true,
						'mode' => 'reset-transport',
						'name' => $name
					],
					$final
				);
			}

			if(($payload['mode'] ?? '') === 'save-default') {
				$name = trim((string)($payload['default_transport'] ?? ''));
				if(!$this->hasTransport($name)) {
					return $this->json(
						[
							'ok' => false,
							'error' => 'Unknown message transport.'
						],
						$final
					);
				}

				$settings = $this->settingsStore->get('messaging', 'default', []);
				$settings['default_transport'] = $name;
				$this->settingsStore->set('messaging', 'default', $settings);
				$this->settingsStore->save();
				return $this->json(['ok' => true], $final);
			}

			$request = $this->normalizeListRequest($payload);
			return $this->json($this->listPage($request), $final);
		} catch(Throwable $exception) {
			return $this->json(['ok' => false, 'error' => $exception->getMessage()], $final);
		}
	}

	/**
	 * List and export share the same authorized registry, filter, sort and page semantics.
	 */
	private function listPage(array $request): array {
		return $this->pageResponse($this->listPageFromRows($this->loadRows(), $request), $request);
	}

	private function hasTransport(string $name): bool {
		return $name !== '' && $this->transportRegistry->getTransport($name) !== null;
	}

	private function loadRows(): array {
		$rows = [];
		foreach($this->transportRegistry->getTransports() as $name => $transport) {
			$settings = $this->transportRegistry->getTransportSettings($name);
			$schema = $transport->getSchema();
			$rows[] = [
				'name' => $name,
				'label' => $transport->getLabel(),
				'is_enabled' => $this->isTransportEnabled($settings, $schema) ? 1 : 0,
				'is_default' => $name === $this->transportRegistry->getDefaultTransportName() ? 1 : 0,
				'settings_summary' => $transport->getSettingsSummary($settings),
				'schema_json' => json_encode(
					$schema,
					JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT
				),
				'settings_json' => json_encode(
					$settings,
					JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT
				)
			];
		}

		return $rows;
	}

	private function isTransportEnabled(array $settings, array $schema): bool {
		if(array_key_exists('enabled', $settings)) {
			return $this->readBool($settings['enabled'], false);
		}

		$properties = isset($schema['properties']) && is_array($schema['properties']) ? $schema['properties'] : [];
		$enabled = isset($properties['enabled']) && is_array($properties['enabled']) ? $properties['enabled'] : [];

		if(array_key_exists('default', $enabled)) {
			return $this->readBool($enabled['default'], false);
		}

		return $properties === [];
	}

	private function readBool(mixed $value, bool $default): bool {
		if(is_bool($value)) {
			return $value;
		}

		if(is_scalar($value)) {
			$normalized = strtolower(trim((string)$value));
			if(in_array($normalized, ['1', 'true', 'yes', 'on', 'enabled'], true)) {
				return true;
			}
			if(in_array($normalized, ['0', 'false', 'no', 'off', 'disabled', ''], true)) {
				return false;
			}
		}

		return $default;
	}

}
