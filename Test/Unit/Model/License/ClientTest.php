<?php
namespace Mageplaza\Core\Test\Unit\Model\License;

use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\HTTP\Client\Curl;
use Magento\Framework\HTTP\Client\CurlFactory;
use Mageplaza\Core\Cron\GetUpdate;
use Mageplaza\Core\Model\License\Client;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[AllowMockObjectsWithoutExpectations]
class ClientTest extends TestCase
{
    /** @dataProvider endpointProvider */
    #[DataProvider('endpointProvider')]
    public function testDefaultAndLocalEndpoints($override, $expected)
    {
        $curl = $this->createMock(Curl::class);
        $params = ['modules' => ['mageplaza/module-osc' => '4.0.0']];
        $curl->expects($this->once())->method('post')->with($expected, $params);
        $curl->method('getStatus')->willReturn(200);
        $curl->method('getBody')->willReturn('{"is_update":false,"modules":{}}');
        $factory = $this->createMock(CurlFactory::class);
        $factory->method('create')->willReturn($curl);
        $deployment = $this->createMock(DeploymentConfig::class);
        $deployment->method('get')->with('mageplaza_core/check_version_url', GetUpdate::CHECK_VERSION_URL)
            ->willReturn($override === null ? GetUpdate::CHECK_VERSION_URL : $override);
        $client = new Client($factory, $this->createMock(LoggerInterface::class), $deployment);
        $this->assertSame(['is_update' => false, 'modules' => []], $client->fetch($params));
    }

    public static function endpointProvider()
    {
        return [[null, GetUpdate::CHECK_VERSION_URL],
            ['https://dashboard.example.test/mageplaza/product/checkversion/', 'https://dashboard.example.test/mageplaza/product/checkversion/']];
    }

    public function testInvalidOverrideNeverCallsAnEndpoint()
    {
        $curl = $this->createMock(Curl::class);
        $curl->expects($this->never())->method('post');
        $factory = $this->createMock(CurlFactory::class);
        $factory->method('create')->willReturn($curl);
        $deployment = $this->createMock(DeploymentConfig::class);
        $deployment->method('get')->willReturn('http://dashboard.example.test/');
        $client = new Client($factory, $this->createMock(LoggerInterface::class), $deployment);
        $this->assertNull($client->fetch([]));
    }

    public function testFetchDisablesExpectContinueHeader()
    {
        $curl = $this->createMock(Curl::class);
        $headers = [];
        $curl->method('addHeader')->willReturnCallback(function ($name, $value) use (&$headers) {
            $headers[$name] = $value;
        });
        $curl->method('getStatus')->willReturn(200);
        $curl->method('getBody')->willReturn('{"is_update":false,"modules":{}}');
        $client = $this->createClient($curl);

        $this->assertSame(['is_update' => false, 'modules' => []], $client->fetch(['modules' => []]));
        $this->assertSame(['Expect' => ''], $headers);
    }

    public function testSendEventDisablesExpectContinueHeader()
    {
        $curl = $this->createMock(Curl::class);
        $headers = [];
        $curl->method('addHeader')->willReturnCallback(function ($name, $value) use (&$headers) {
            $headers[$name] = $value;
        });
        $curl->method('getStatus')->willReturn(200);
        $client = $this->createClient($curl);

        $this->assertTrue($client->sendEvent(['event' => 'click']));
        $this->assertSame(['Expect' => '', 'Content-Type' => 'application/json'], $headers);
    }

    public function testFetchLogsInterimStatusAsFailure()
    {
        $curl = $this->createMock(Curl::class);
        $curl->method('getStatus')->willReturn(100);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning')->with('Mageplaza extension check failed: HTTP 100');
        $client = $this->createClient($curl, $logger);

        $this->assertNull($client->fetch(['modules' => []]));
    }

    private function createClient($curl, $logger = null)
    {
        $factory = $this->createMock(CurlFactory::class);
        $factory->method('create')->willReturn($curl);
        $deployment = $this->createMock(DeploymentConfig::class);
        $deployment->method('get')->willReturn(GetUpdate::CHECK_VERSION_URL);

        return new Client($factory, $logger ?: $this->createMock(LoggerInterface::class), $deployment);
    }
}
