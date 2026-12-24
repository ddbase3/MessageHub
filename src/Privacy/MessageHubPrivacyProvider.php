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

namespace Base3\MessageHub\Privacy;

use Base3\CoreFoundation\Authorization\Api\IAuthorizationService;
use Base3\CoreFoundation\Configuration\Api\IConfiguration;
use Base3\CoreFoundation\Privacy\Base\AbstractPrivacyProvider;
use Base3\CoreFoundation\Privacy\Dto\PrivacyOperation;
use Base3\CoreFoundation\Privacy\Dto\PrivacyOutcome;
use Base3\CoreFoundation\Privacy\Dto\PrivacyProcessingInformation;
use Base3\CoreFoundation\Privacy\Dto\PrivacyProviderRequest;
use Base3\CoreFoundation\Privacy\Dto\PrivacyProviderResult;
use Base3\CoreFoundation\Privacy\Dto\PrivacySubject;
use Base3\CoreFoundation\Translation\Api\ITranslation;
use RuntimeException;
use Base3\MessageHub\Service\MessageUserDataService;
use Base3\MessagingFoundation\Api\IMessageUserDataService;

/**
 * Owner participant for native-account messaging, not an address-matching service.
 */
final class MessageHubPrivacyProvider extends AbstractPrivacyProvider {

	private const DATASETS = ['preferences', 'inbox', 'queue', 'delivery'];

	public function __construct(
		private readonly IConfiguration $configuration,
		private readonly IAuthorizationService $authorization,
		private readonly ITranslation $translation,
		private readonly IMessageUserDataService $userData
	) {}

	public static function getName(): string {
		return 'messagehubprivacyprovider';
	}

	/**
	 * Verify the exact deployment and authority before any owner read or write.
	 * @return string|null Native account ID, or null for a verified external selector
	 * @throws RuntimeException If the scope is not this installation
	 */
	private function account(PrivacySubject $subject): ?string {
		$instance = $this->configuration->getString('privacydesk', 'instance_id');
		if ($instance === '' || $subject->instance !== $instance
			|| $subject->authority !== $this->authorization->getDefaultAuthority()) {
			throw new RuntimeException('Privacy subject is outside this installation.');
		}
		if ($subject->account === null) {
			return null;
		}
		$id = (string)$subject->account->id;
		if (trim($id) === '' || $id === 'internal') {
			throw new RuntimeException('Invalid native privacy subject.');
		}
		return $id;
	}

	public function describe(PrivacySubject $subject): array {
		$this->account($subject);
		return [
			new PrivacyProcessingInformation(
				'account_messaging',
				$this->translation->translate('MessageHubPrivacy', 'processing', 'purpose'),
				[
					'notification_choices',
					'verified_destinations',
					'inbox',
					'queued_messages',
					'delivery_history',
					'attachment_descriptors'
				],
				['native_account', 'message_source', 'notification_preferences'],
				['authorized_recipient', 'configured_message_transports', 'authorized_operators'],
				$this->translation->translate('MessageHubPrivacy', 'processing', 'retention')
			)
		];
	}

	public function getCapabilities(PrivacySubject $subject): array {
		if ($this->account($subject) === null || !$this->userData instanceof MessageUserDataService) {
			return [PrivacyOperation::INFORMATION];
		}
		return [
			PrivacyOperation::INFORMATION,
			PrivacyOperation::ACCESS,
			PrivacyOperation::PORTABILITY,
			PrivacyOperation::RECTIFICATION,
			PrivacyOperation::OBJECTION,
			PrivacyOperation::ERASURE
		];
	}

	public function execute(PrivacyProviderRequest $request): PrivacyProviderResult {
		$id = $this->account($request->request->subject);
		$operation = $request->request->operation;
		if ($operation === PrivacyOperation::INFORMATION) {
			return new PrivacyProviderResult(
				PrivacyOutcome::COMPLETE,
				'',
				array_map(
					static fn(PrivacyProcessingInformation $activity): array => get_object_vars($activity),
					$this->describe($request->request->subject)
				)
			);
		}
		if ($id === null || !$this->userData instanceof MessageUserDataService) {
			return new PrivacyProviderResult(PrivacyOutcome::UNAVAILABLE, 'native_owner_unavailable');
		}
		if ($operation === PrivacyOperation::ACCESS || $operation === PrivacyOperation::PORTABILITY) {
			return $this->export($request, $id, $operation === PrivacyOperation::PORTABILITY);
		}
		$scope = $request->request->parameters['MessageHub'] ?? null;
		if (!is_array($scope) || $request->cursor !== null) {
			return new PrivacyProviderResult(
				PrivacyOutcome::UNSUPPORTED,
				'explicit_messaging_scope_required'
			);
		}
		if ($operation === PrivacyOperation::RECTIFICATION || $operation === PrivacyOperation::OBJECTION) {
			$template = $scope['template_id'] ?? null;
			$channels = $operation === PrivacyOperation::OBJECTION ? [] : ($scope['channels'] ?? null);
			if (($scope['scope'] ?? '') !== 'notification_choice' || !is_string($template) || $template === ''
				|| !is_array($channels) || !array_is_list($channels)) {
				return new PrivacyProviderResult(
					PrivacyOutcome::UNSUPPORTED,
					'notification_choice_scope_required'
				);
			}
			$this->userData->changeChoice($id, $template, $channels);
			// The selected destination is rechecked by the existing delivery
			// service. Already started external sends cannot be recalled.
			return new PrivacyProviderResult(PrivacyOutcome::COMPLETE, 'notification_choice_updated');
		}
		if ($operation === PrivacyOperation::ERASURE && ($scope['scope'] ?? '') === 'inbox_copy'
			&& is_string($scope['queue_id'] ?? null) && $scope['queue_id'] !== '') {
			$this->userData->eraseInboxCopy($id, $scope['queue_id']);
			return new PrivacyProviderResult(PrivacyOutcome::COMPLETE, 'inbox_copy_absent');
		}
		return new PrivacyProviderResult(PrivacyOutcome::UNSUPPORTED, 'owner_review_required');
	}

	private function export(PrivacyProviderRequest $request, string $id, bool $portable): PrivacyProviderResult {
		$datasets = $portable ? ['choices'] : self::DATASETS;
		$dataset = $datasets[0];
		$after = '';
		if ($request->cursor !== null) {
			$cursor = json_decode($request->cursor, true, 512, JSON_THROW_ON_ERROR);
			if (!is_array($cursor) || !in_array($cursor['dataset'] ?? null, $datasets, true)
				|| !is_string($cursor['after'] ?? null)) {
				throw new RuntimeException('Invalid messaging export cursor.');
			}
			$dataset = $cursor['dataset'];
			$after = $cursor['after'];
		}
		$limit = min($request->limit, 20);
		$index = array_search($dataset, $datasets, true);
		$rows = $this->userData->privacyPage($id, $dataset, $after, $limit + 1);
		$records = array_slice($rows, 0, $limit, true);
		$next = null;
		if (count($rows) > $limit) {
			$next = ['dataset' => $dataset, 'after' => (string)array_key_last($records)];
		} elseif (isset($datasets[$index + 1])) {
			$next = ['dataset' => $datasets[$index + 1], 'after' => ''];
		}
		if ($next !== null) {
			return new PrivacyProviderResult(
				PrivacyOutcome::PARTIAL,
				'more_records',
				array_values($records),
				[],
				json_encode($next, JSON_THROW_ON_ERROR)
			);
		}
		return new PrivacyProviderResult(
			PrivacyOutcome::COMPLETE,
			'native_account_projection',
			array_values($records)
		);
	}
}
