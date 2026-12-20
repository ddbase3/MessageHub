<?php declare(strict_types=1);

namespace Base3\MessageHub\Display;

use Base3\ResourceFoundation\Api\IReportExporter;
use Base3\ResourceFoundation\Dto\QueryResult;
use InvalidArgumentException;

trait MessageGridTrait {

	use AdminDisplayTrait;

	private function exporters(): array {
		$result = [];
		foreach (['json', 'csv'] as $name) {
			$exporter = $this->classMap->getInstanceByInterfaceName(IReportExporter::class, $name . 'reportexporter');
			if ($exporter instanceof IReportExporter) $result[$name] = $exporter;
		}
		return $result;
	}

	private function configureExport(): void {
		$this->view->assign('formats', array_keys($this->exporters()));
		$this->view->assign('export_fields', self::EXPORT_FIELDS);
	}

	/** Call only after feature and session checks. The list owner scopes every row. */
	private function exportRecords(array $data): array {
		$exporter = $this->exporters()[$data['format'] ?? ''] ?? null;
		$fields = $data['fields'] ?? [];
		$scope = $data['scope'] ?? '';
		if (!$exporter || !is_array($fields) || !array_is_list($fields) || !$fields
			|| array_diff($fields, self::EXPORT_FIELDS) || count($fields) !== count(array_unique($fields))
			|| !in_array($scope, ['selected', 'filtered', 'all'], true)) {
			throw new InvalidArgumentException();
		}
		$request = $this->normalizeListRequest($scope === 'filtered' ? $data : []);
		$request['page'] = 1;
		$request['pageSize'] = 250;
		$ids = [];
		if ($scope === 'selected') {
			$ids = $data['ids'] ?? [];
			if (!is_array($ids) || !array_is_list($ids) || !$ids || count($ids) > 250
				|| array_filter($ids, 'is_string') !== $ids || count(array_unique($ids)) !== count($ids)) {
				throw new InvalidArgumentException();
			}
			$request['ids'] = $ids;
		}
		$request['allFolders'] = $scope !== 'filtered';
		$page = $this->listPage($request);
		if ($page['total'] > 250 || count($page['data']) !== $page['total']
			|| ($ids && (count($ids) !== $page['total'] || array_diff($ids, array_column($page['data'], $this->recordIdKey()))))) {
			throw new InvalidArgumentException();
		}
		$rows = [];
		foreach ($page['data'] as $record) {
			$row = [];
			foreach ($fields as $key) $row[$key] = $record[$key] ?? null;
			$rows[] = $row;
		}
		$columns = array_map(static fn($field) => ['name' => $field, 'field' => $field], $fields);
		$content = (clone $exporter)->setResult(new QueryResult($columns, $rows))->toString();
		if (strlen($content) > 8388608) throw new InvalidArgumentException();
		return ['ok' => true, 'content' => $content];
	}
}
