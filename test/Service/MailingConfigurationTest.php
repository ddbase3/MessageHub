<?php declare(strict_types=1);

namespace Base3\MessageHub\Test\Service;

use Base3\CoreFoundation\Api\IClassMap;
use Base3\CoreFoundation\Settings\Api\ISettingsStore;
use Base3\CoreFoundation\Settings\FixedSettingsDefinitionAvailability;
use Base3\CoreFoundation\Usermanager\Api\IAudienceCatalog;
use Base3\CoreFoundation\Worker\Api\IJobExecutionPolicy;
use Base3\MessagingFoundation\Api\IMailingDefinition;
use Base3\MessageHub\Service\MailingConfiguration;
use PHPUnit\Framework\TestCase;

final class MailingConfigurationTest extends TestCase {

	public function testDiscoveredMailingIsListedWithoutPersistingOrCheckingRecipients(): void {
		$definition = new MailingDefinitionFixture();
		$map = $this->createMock(IClassMap::class);
		$map->method('getInstancesByInterface')->with(IMailingDefinition::class)->willReturn([$definition]);
		$store = $this->createMock(ISettingsStore::class);
		$store->expects(self::never())->method('set');
		$store->expects(self::never())->method('save');
		$catalog = $this->createMock(IAudienceCatalog::class);
		$catalog->expects(self::never())->method('validateAudience');
		$configuration = new MailingConfiguration($map, $store, new FixedSettingsDefinitionAvailability(), $catalog);
		self::assertSame(['audiencetestmailing' => $definition], $configuration->definitions());

		$unavailable = new FixedSettingsDefinitionAvailability(['audiencetestmailing' => false]);
		self::assertSame([], (new MailingConfiguration($map, $store, $unavailable, $catalog))->definitions());
	}

	public function testPolicyValidationAndIsolationWithoutSettingsWrites(): void {
		$map=$this->createStub(IClassMap::class);
		$policy=$this->createStub(IJobExecutionPolicy::class);
		$policy->method('getSchema')->willReturn(['type'=>'object','required'=>['seconds'],'properties'=>['seconds'=>['type'=>'integer'],'id'=>['type'=>'string']]]);
		$map->method('getInstanceByInterfaceName')->willReturn($policy);
		$resolver=new \Base3\CoreFoundation\Worker\Policy\JobExecutionPolicyResolver($map);
		$input=['policy'=>'intervaljobpolicy','data'=>['seconds'=>60,'id'=>'untrusted']];
		$a=$resolver->isolated($input,'mailing-a');
		$b=$resolver->isolated($input,'mailing-b');
		self::assertNotSame($a['data']['id'],$b['data']['id']);
		self::assertNotSame('untrusted',$a['data']['id']);
		self::assertSame($a,$resolver->isolated($input,'mailing-a'));
		$this->expectException(\InvalidArgumentException::class);
		$resolver->isolated(['policy'=>'intervaljobpolicy','data'=>['seconds'=>'invalid']],'mailing-a');
	}
}
