<?php declare(strict_types=1);

namespace Base3\MessageHub\Test\Fixture;

use Base3\CoreFoundation\Api\IClassMap;
use Base3\CoreFoundation\Settings\Api\ISettingsStore;
use Base3\CoreFoundation\Settings\FixedSettingsDefinitionAvailability;
use Base3\MessageHub\Service\MessageConfiguration;

trait VariantConfigurationFixture {

	private function variantConfiguration(): MessageConfiguration {
		$map = $this->createStub(IClassMap::class);
		$map->method('getInstancesByInterface')->willReturn([]);
		return new MessageConfiguration($map, $this->createStub(ISettingsStore::class), new FixedSettingsDefinitionAvailability());
	}
}
