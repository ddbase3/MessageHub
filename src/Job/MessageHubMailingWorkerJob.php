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

namespace Base3\MessageHub\Job;

use Base3\CoreFoundation\Configuration\Api\IConfiguration;
use Base3\CoreFoundation\Logger\Api\ILogger;
use Base3\CoreFoundation\State\Api\IStateStore;
use Base3\CoreFoundation\Worker\Api\IJob;
use Base3\MessageHub\Service\MailingConfiguration;
use Base3\MessageHub\Service\MailingRecipients;
use Base3\MessageHub\Service\MailingService;
use Base3\MessagingFoundation\Api\IMailingDefinition;
use Throwable;

/**
 * Single job under MasterWorker. Never invoked synchronously by a display.
 */
final class MessageHubMailingWorkerJob implements IJob {
	private const LIMIT = 20;

	public function __construct(
		private readonly MailingConfiguration $mailings,
		private readonly MailingRecipients $recipients,
		private readonly MailingService $service,
		private readonly IStateStore $state,
		private readonly IConfiguration $configuration,
		private readonly ILogger $logger
	) {}

	public static function getName(): string { return 'messagehubmailingworkerjob'; }

	public static function key(string $id, string $part): string {
		return 'messagehub.mailing.' . hash('sha256', $id) . '.' . $part;
	}

	public function isActive() {
		return $this->configuration->getBool('job', self::getName() . '.active', true);
	}

	public function getPriority() {
		return max(1, $this->configuration->getInt('job', self::getName() . '.priority', 1));
	}

	public function go() {
		$completed = 0;
		foreach ($this->mailings->definitions() as $id => $definition) {
			try {
				if ($this->run($definition)) $completed++;
			} catch (Throwable) {
				try {
					$this->state->set(self::key($id, 'status'), 'error');
					$this->state->flush();
				} catch (Throwable) {}
				$this->logger->warning(
					'Mailing execution failed',
					[
						'scope' => 'messagehub',
						'mailing' => $id
					]
				);
			}
		}
		return 'Mailing runs completed: ' . $completed;
	}

	private function run(IMailingDefinition $definition): bool {
		$id = $definition::getId();
		$settings = $this->mailings->effective($definition);
		$runKey = self::key($id, 'run');
		$requestKey = self::key($id, 'requested');
		$run = $this->state->get($runKey);
		$request = $this->state->get($requestKey);
		$policy = $this->mailings->policy($definition, $settings);
		// A manual request is a marker, not a parallel executor. A completed
		// request token is not accepted again after a crash during finalization.
		$requested = is_string($request) && $request !== $this->state->get(self::key($id, 'handled'));
		if (!$settings['enabled'] && !$requested && !is_array($run)) return false;
		if (is_array($run) && !$settings['enabled'] && empty($run['manual'])) {
			$this->state->delete($runKey);
			$this->state->set(self::key($id, 'status'), 'disabled');
			$this->state->flush();
			return false;
		}
		$job = self::getName() . '_' . hash('sha256', $id);
		$due = $policy->shouldRun($job);
		if (!is_array($run)) {
			if (!$requested && !$due) return false;
			$run = [
				'id' => bin2hex(random_bytes(16)),
				'time' => time(),
				'cursor' => '',
				'manual' => $requested ? $request : null,
				'phase' => 'generate'
			];
			$this->state->set($runKey, $run);
			$this->state->flush();
			if ($this->state->get($runKey) !== $run) throw new \RuntimeException('Run marker unavailable.');
		}
		if ($run['phase'] === 'generate') {
			$this->state->set(self::key($id, 'status'), 'running');
			$rows = $this->recipients->resolve($id, $settings['audience']);
			$count = 0;
			foreach ($rows as $owner => $row) {
				if (strcmp($owner, $run['cursor']) <= 0) continue;
				if ($count >= self::LIMIT) return false;
				if ($row['reason'] === 'eligible') {
					$this->service->queue(
						$definition,
						$settings['configuration'],
						$row['user'],
						$run['id'],
						$run['time'],
						'regular'
					);
				}
				// Durable after every accepted recipient. Queue PK is the
				// authoritative duplicate guard if the process dies before this.
				$run['cursor'] = $owner;
				$this->state->set($runKey, $run);
				$this->state->flush();
				$count++;
			}
			$run['phase'] = 'mark';
			$this->state->set($runKey, $run);
			$this->state->flush();
		}
		if ($run['phase'] !== 'marked') {
			$policy->markRun($job);
			$run['phase'] = 'marked';
			$this->state->set($runKey,$run);
			$this->state->flush();
		}
		$this->state->set(self::key($id, 'last'), time());
		$this->state->set(self::key($id, 'status'), 'complete');
		if (is_string($run['manual'])) $this->state->set(self::key($id, 'handled'), $run['manual']);
		$this->state->flush();
		$this->state->delete($runKey);
		$this->state->flush();
		return true;
	}
}
