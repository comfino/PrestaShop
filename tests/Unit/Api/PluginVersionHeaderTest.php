<?php
/**
 * Copyright since 2007 PrestaShop SA and Contributors
 * PrestaShop is an International Registered Trademark & Property of PrestaShop SA
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Open Software License (OSL 3.0)
 * that is bundled with this package in the file LICENSE.md.
 * It is also available through the world-wide-web at this URL:
 * https://opensource.org/licenses/OSL-3.0
 * If you did not receive a copy of the license and are unable to
 * obtain it through the world-wide-web, please send an email
 * to license@prestashop.com so we can send you a copy immediately.
 *
 * DISCLAIMER
 *
 * Do not edit or add to this file if you wish to upgrade PrestaShop to newer
 * versions in the future. If you wish to customize PrestaShop for your
 * needs please refer to https://devdocs.prestashop.com/ for more information.
 *
 * @author    PrestaShop SA and Contributors <contact@prestashop.com>
 * @copyright Since 2007 PrestaShop SA and Contributors
 * @license   https://opensource.org/licenses/OSL-3.0 Open Software License (OSL 3.0)
 */

namespace Comfino\Tests\Unit\Api;

use Comfino\Common\Backend\Factory\ApiServiceFactory;
use Comfino\Common\Backend\RestEndpointManager;
use ComfinoExternal\Psr\Http\Message\ResponseInterface;
use ComfinoExternal\Sunrise\Http\Factory\ServerRequestFactory;
use ComfinoExternal\Sunrise\Http\Factory\StreamFactory;
use PHPUnit\Framework\TestCase;

/**
 * The signed endpoints tell the platform and module versions only to a caller whose signature was verified, so a
 * request that fails authorization learns nothing about the installation.
 */
class PluginVersionHeaderTest extends TestCase
{
    const API_KEY = 'PRODUCTION_KEY_1234567890';
    const REQUEST_BODY = '{"COMFINO_DEBUG":true}';
    const HEADER = 'Comfino-Plugin';

    protected function setUp()
    {
        parent::setUp();

        RestEndpointManager::reset();
    }

    protected function tearDown()
    {
        RestEndpointManager::reset();

        parent::tearDown();
    }

    public function testUnsignedRequestGetsNoVersionHeader()
    {
        $response = $this->createEndpointManager()->processRequest(null, $this->createRequest(null));

        $this->assertSame(401, $response->getStatusCode());
        $this->assertFalse($response->hasHeader(self::HEADER));
    }

    public function testWronglySignedRequestGetsNoVersionHeader()
    {
        $response = $this->createEndpointManager()->processRequest(
            null,
            $this->createRequest(hash('sha3-256', 'WRONG_KEY_1234567890' . self::REQUEST_BODY))
        );

        $this->assertSame(403, $response->getStatusCode());
        $this->assertFalse($response->hasHeader(self::HEADER));
    }

    public function testSignedRequestGetsVersionHeader()
    {
        $response = $this->createEndpointManager()->processRequest(null, $this->createSignedRequest());

        $this->assertNotContains($response->getStatusCode(), [401, 403]);
        $this->assertSame([sprintf('PrestaShop %s, Comfino %s', _PS_VERSION_, COMFINO_VERSION)], $response->getHeader(self::HEADER));
    }

    /**
     * The endpoint manager is a singleton: a verified request must not leave the header switched on for a later
     * rejected one handled by the same instance.
     */
    public function testRejectedRequestAfterSignedOneGetsNoVersionHeader()
    {
        $manager = $this->createEndpointManager();

        $this->assertTrue($manager->processRequest(null, $this->createSignedRequest())->hasHeader(self::HEADER));

        $response = $manager->processRequest(null, $this->createRequest(null));

        $this->assertSame(401, $response->getStatusCode());
        $this->assertFalse($response->hasHeader(self::HEADER));
    }

    /**
     * @return RestEndpointManager
     */
    private function createEndpointManager()
    {
        return (new ApiServiceFactory())->createService('PrestaShop', _PS_VERSION_, COMFINO_VERSION, [self::API_KEY]);
    }

    private function createSignedRequest()
    {
        return $this->createRequest(hash('sha3-256', self::API_KEY . self::REQUEST_BODY));
    }

    /**
     * @param string|null $crSignature
     */
    private function createRequest($crSignature)
    {
        $request = (new ServerRequestFactory())
            ->createServerRequest('POST', 'https://shop.example/module/comfino/configuration')
            ->withBody((new StreamFactory())->createStream(self::REQUEST_BODY));

        return $crSignature !== null ? $request->withHeader('CR-Signature', $crSignature) : $request;
    }
}
