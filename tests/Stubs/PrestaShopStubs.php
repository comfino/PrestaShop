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

/*
 * Minimal in-memory doubles of the PrestaShop classes the module code reaches in unit tests. They implement only the
 * calls the tested code makes; extend them when a new test needs more. Comfino\Tests\TestState::reset() clears them.
 */

if (!class_exists('Configuration', false)) {
    class Configuration
    {
        /** @var array<string, mixed> Values keyed by "name|idShopGroup|idShop" (0 = unset scope level). */
        public static $values = [];

        public static function get($key, $idLang = null, $idShopGroup = null, $idShop = null, $default = false)
        {
            // PrestaShop's shop -> group -> global fallback.
            foreach ([[(int) $idShopGroup, (int) $idShop], [(int) $idShopGroup, 0], [0, 0]] as [$group, $shop]) {
                if (array_key_exists("$key|$group|$shop", self::$values)) {
                    return self::$values["$key|$group|$shop"];
                }
            }

            return $default;
        }

        public static function updateValue($key, $values, $html = false, $idShopGroup = null, $idShop = null): bool
        {
            self::$values[$key . '|' . (int) $idShopGroup . '|' . (int) $idShop] = $values;

            return true;
        }

        public static function hasKey($key, $idLang = null, $idShopGroup = null, $idShop = null): bool
        {
            return array_key_exists($key . '|' . (int) $idShopGroup . '|' . (int) $idShop, self::$values);
        }

        public static function getGlobalValue($key, $idLang = null)
        {
            return self::$values["$key|0|0"] ?? false;
        }

        public static function updateGlobalValue($key, $values, $html = false): bool
        {
            return self::updateValue($key, $values, $html, 0, 0);
        }
    }
}

if (!class_exists('Db', false)) {
    class Db
    {
        /** @var string[] SQL passed to getValue(), in call order. */
        public static $queries = [];
        /** @var callable|null Maps the SQL passed to getValue() to its result; null makes every query return false. */
        public static $valueResolver;
        /** @var string[] SQL passed to execute() and executeS(), in call order. */
        public static $executed = [];
        /** @var callable|null Maps the SQL passed to executeS() to its rows (false = failed query); null returns []. */
        public static $rowsResolver;
        /** @var bool Result of execute(). */
        public static $executeResult = true;
        /** @var int */
        public static $affectedRows = 1;
        /** @var int */
        public static $insertId = 1;

        /** @var self|null */
        private static $instance;

        public static function getInstance($master = true): self
        {
            return self::$instance ?? (self::$instance = new self());
        }

        public function getValue($sql, $useCache = true): bool
        {
            self::$queries[] = $sql;

            return self::$valueResolver !== null ? (self::$valueResolver)($sql) : false;
        }

        public function getVersion(): string
        {
            return '8.0.0-test';
        }

        public function execute($sql, $useCache = true): bool
        {
            self::$executed[] = $sql;

            return self::$executeResult;
        }

        public function executeS($sql, $array = true, $useCache = true)
        {
            self::$executed[] = $sql;

            return self::$rowsResolver !== null ? (self::$rowsResolver)($sql) : [];
        }

        public function Affected_Rows(): int
        {
            return self::$affectedRows;
        }

        public function Insert_ID(): int
        {
            return self::$insertId;
        }

        public function getMsgError(): string
        {
            return 'test error';
        }

        public function escape($string, $htmlOk = false, $bqSql = false): string
        {
            return addslashes((string) $string);
        }
    }
}

if (!class_exists('Shop', false)) {
    class Shop
    {
        public const CONTEXT_SHOP = 1;
        public const CONTEXT_GROUP = 2;
        public const CONTEXT_ALL = 4;

        /** @var bool */
        public static $featureActive = false;
        /** @var int */
        public static $context = self::CONTEXT_ALL;
        /** @var int|null */
        public static $contextShopId;
        /** @var int|null */
        public static $contextShopGroupId;
        /** @var array<int, int> Shop group of each shop, by shop ID. */
        public static $shopGroups = [];
        /** @var array<int, string> Shop names by shop ID (getShops(), getShop()). */
        public static $shops = [];

        public static function isFeatureActive(): bool
        {
            return self::$featureActive;
        }

        public static function getContext(): int
        {
            return self::$context;
        }

        public static function getContextShopID($nullIfNoShop = false): ?int
        {
            return self::$contextShopId;
        }

        public static function getContextShopGroupID($nullIfNoShop = false): ?int
        {
            return self::$contextShopGroupId;
        }

        public static function getGroupFromShop($shopId, $asId = true)
        {
            return self::$shopGroups[(int) $shopId] ?? false;
        }

        public static function getShops($active = true, $idShopGroup = null, $getAsListId = false): array
        {
            if ($getAsListId) {
                return array_combine(array_keys(self::$shops), array_keys(self::$shops)) ?: [];
            }

            $shops = [];

            foreach (self::$shops as $idShop => $name) {
                $shops[$idShop] = ['id_shop' => $idShop, 'name' => $name];
            }

            return $shops;
        }

        public static function getShop($idShop)
        {
            return isset(self::$shops[(int) $idShop]) ? ['id_shop' => (int) $idShop, 'name' => self::$shops[(int) $idShop]] : false;
        }

        /**
         * Test helper: switches the ambient context to one shop of an active Multistore install.
         */
        public static function setShopContext(int $idShop, int $idShopGroup = 1): void
        {
            self::$featureActive = true;
            self::$context = self::CONTEXT_SHOP;
            self::$contextShopId = $idShop;
            self::$contextShopGroupId = $idShopGroup;
        }
    }
}

if (!class_exists('Link', false)) {
    class Link
    {
        public function getModuleLink($module, $controller = 'default', array $params = [], $ssl = null, $idLang = null): string
        {
            return "https://shop.test/module/$module/$controller" . (!empty($params) ? '?' . http_build_query($params) : '');
        }
    }
}

if (!class_exists('Context', false)) {
    class Context
    {
        /** @var Link */
        public $link;
        /** @var object */
        public $language;

        /** @var self|null */
        private static $instance;

        public static function getContext(): ?Context
        {
            if (self::$instance === null) {
                self::$instance = new self();
                self::$instance->link = new Link();
                self::$instance->language = (object) ['id' => 1, 'iso_code' => 'pl'];
            }

            return self::$instance;
        }
    }
}

if (!class_exists('Cookie', false)) {
    class Cookie
    {
        /** @var array<string, mixed> */
        private $data = [];

        public function __set($name, $value)
        {
            $this->data[$name] = $value;
        }

        public function __get($name)
        {
            return $this->data[$name] ?? null;
        }

        public function __isset($name)
        {
            return isset($this->data[$name]);
        }

        public function write()
        {
        }
    }
}

if (!class_exists('Validate', false)) {
    class Validate
    {
        public static function isInt($value): bool
        {
            return ((string) (int) $value === (string) $value) || is_int($value);
        }

        public static function isLoadedObject($object): bool
        {
            return is_object($object) && !empty($object->id);
        }
    }
}

if (!class_exists('Cart', false)) {
    class Cart
    {
        const BOTH = 3;
        const ONLY_SHIPPING = 5;

        public $id = 1;
        public $id_carrier = 0;
        public $id_address_delivery = 0;
        public $id_address_invoice = 0;

        /** @var float Order total with taxes (BOTH) */
        public $orderTotal = 0.0;
        /** @var float Shipping with taxes (ONLY_SHIPPING) */
        public $shippingTotal = 0.0;

        public function getOrderTotal($withTaxes = true, $type = self::BOTH)
        {
            return $type === self::ONLY_SHIPPING ? $this->shippingTotal : $this->orderTotal;
        }

        public function getProducts()
        {
            return [];
        }

        public function getAddressCollection()
        {
            return [];
        }
    }
}

if (!class_exists('Carrier', false)) {
    class Carrier
    {
        public $id = 0;

        public function __construct($id = null)
        {
            $this->id = (int) $id;
        }

        public static function getIdTaxRulesGroupByIdCarrier($idCarrier)
        {
            return 0;
        }
    }
}
