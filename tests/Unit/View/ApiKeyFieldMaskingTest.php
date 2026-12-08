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

namespace Comfino\Tests\Unit\View;

use Comfino\View\ApiKeyField;
use PHPUnit\Framework\TestCase;

/**
 * Masked API key fields: a saved key is never written into the form, only a hint with its last characters. The
 * decisions are made on the value stored in the scope being edited.
 */
class ApiKeyFieldMaskingTest extends TestCase
{
    const ROOT = __DIR__ . '/../../..';
    const STORED = 'stored-api-key-0123abcd';

    public function testHintShowsTheLastFourCharacters()
    {
        $this->assertSame('abcd', ApiKeyField::getHint(self::STORED));
        $this->assertSame('', ApiKeyField::getHint(''));
        $this->assertSame('', ApiKeyField::getHint(null));
        $this->assertSame('', ApiKeyField::getHint('abcd'), 'A key this short would be shown whole.');
    }

    public function testEmptySubmissionKeepsTheStoredKey()
    {
        $this->assertSame(
            ['action' => ApiKeyField::ACTION_KEEP, 'value' => self::STORED, 'valid' => true],
            ApiKeyField::resolve('', self::STORED, false, true)
        );
        $this->assertSame(ApiKeyField::ACTION_KEEP, ApiKeyField::resolve('   ', self::STORED, false, false)['action']);
    }

    public function testNewKeyReplacesTheStoredOne()
    {
        $this->assertSame(
            ['action' => ApiKeyField::ACTION_SET, 'value' => 'new-key-9876', 'valid' => true],
            ApiKeyField::resolve(' new-key-9876 ', self::STORED, false, true)
        );
    }

    public function testRemoveCheckboxClearsOnlyTheOptionalKey()
    {
        $this->assertSame(
            ['action' => ApiKeyField::ACTION_CLEAR, 'value' => '', 'valid' => true],
            ApiKeyField::resolve('', self::STORED, true, false)
        );
        $this->assertSame(ApiKeyField::ACTION_KEEP, ApiKeyField::resolve('', self::STORED, true, true)['action']);
    }

    public function testRequiredKeyIsSatisfiedByTheStoredOrTheNewValue()
    {
        $this->assertTrue(ApiKeyField::resolve('', self::STORED, false, true)['valid']);
        $this->assertTrue(ApiKeyField::resolve('new-key-9876', '', false, true)['valid']);
        $this->assertFalse(ApiKeyField::resolve('', '', false, true)['valid']);
        $this->assertTrue(ApiKeyField::resolve('', '', false, false)['valid']);
    }

    public function testTemplateNeverPrintsTheKey()
    {
        $variables = ApiKeyField::getTemplateVariables('COMFINO_API_KEY', self::STORED, false);

        $this->assertNotContains(self::STORED, json_encode($variables));
        $this->assertSame('abcd', $variables['api_key_field_hint']);

        $template = file_get_contents(self::ROOT . '/views/templates/admin/_configure/api-key-field.tpl');

        $this->assertContains('type="password"', $template);
        $this->assertContains('value=""', $template);
        $this->assertContains('autocomplete="new-password"', $template);
        $this->assertContains('spellcheck="false"', $template);
        $this->assertNotRegExp('/value="\{\$/', $template);
    }

    public function testSettingsFormRendersBothKeysMaskedAndHelperFormGetsNoValue()
    {
        $settingsForm = file_get_contents(self::ROOT . '/src/View/SettingsForm.php');

        $this->assertContains("self::renderApiKeyField(\n                                    'COMFINO_API_KEY'", $settingsForm);
        $this->assertContains("self::renderApiKeyField('COMFINO_SANDBOX_API_KEY', true)", $settingsForm);

        $formManager = file_get_contents(self::ROOT . '/src/View/FormManager.php');

        $this->assertRegExp(
            "/'COMFINO_API_KEY' \|\| \\\$optionName === 'COMFINO_SANDBOX_API_KEY'\) \{\s+\\\$helper->fields_value\[\\\$optionName\] = '';/",
            $formManager
        );
    }

    public function testKeptKeyIsNotWrittenSoNoScopeGetsAnotherScopesKey()
    {
        $settingsForm = file_get_contents(self::ROOT . '/src/View/SettingsForm.php');

        $this->assertContains(
            "if (\$apiKeyField['action'] === ApiKeyField::ACTION_KEEP) {\n                            unset(\$configurationOptions[\$optionName]);",
            $settingsForm
        );
    }
}
