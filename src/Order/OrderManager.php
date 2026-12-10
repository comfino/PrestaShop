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

namespace Comfino\Order;

use Comfino\Common\Shop\Cart;
use Comfino\Configuration\ConfigManager;
use Comfino\Shop\Order\Cart\CartItem;
use Comfino\Shop\Order\Cart\CartItemInterface;
use Comfino\Shop\Order\Cart\Product;
use Comfino\Shop\Order\Customer;
use Comfino\Shop\Order\Customer\Address;
use Comfino\Tools;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Manages order and cart data conversion between PrestaShop entities and ComfinoPay API structures.
 *
 * This class provides static methods for:
 * - Converting PrestaShop carts and orders to ComfinoPay cart objects.
 * - Extracting customer information from PrestaShop entities.
 * - Handling product categories, images, and tax calculations.
 * - Currency validation for payment processing.
 */
final class OrderManager
{
    /**
     * Converts a PrestaShop cart entity to ComfinoPay cart structure.
     *
     * This method extracts all cart data including products, prices, taxes, and delivery costs,
     * then transforms it into the format required by ComfinoPay API. It handles:
     * - Total value calculation with optional price modifier.
     * - Product details including categories, images, and EAN codes.
     * - Tax calculations for both products and delivery.
     * - Net and gross price separation.
     *
     * @param \Cart $cart PrestaShop cart entity to convert
     * @param int $priceModifier Optional price modifier in cents (e.g., custom commission)
     * @param bool $loadProductCategories Whether to load product category names into cart items
     *
     * @return Cart ComfinoPay cart structure with all product and delivery information
     *
     * @throws \InvalidArgumentException If total value is negative or exceeds PHP_INT_MAX
     * @throws \Exception If product or carrier loading fails
     */
    public static function getShopCart(\Cart $cart, int $priceModifier, bool $loadProductCategories = false): Cart
    {
        $products = $cart->getProducts();
        $totalValue = (int) round(round($cart->getOrderTotal(), 2) * 100);

        if ($totalValue <= 0 && !empty($products)) {
            try {
                $productsTotal = array_sum(array_map(
                    static function (array $row): float {
                        return isset($row['total_wt']) && is_numeric($row['total_wt']) ? (float) $row['total_wt'] : 0.0;
                    },
                    $products
                ));

                $totalValue = (int) round(round($productsTotal + $cart->getTotalShippingCost(), 2) * 100);
            } catch (\Throwable $e) {
                // Keep the original (likely 0) total rather than letting a broken fallback break payment checks.
            }
        }

        if ($totalValue < 0) {
            throw new \InvalidArgumentException('Total value must be greater than 0.');
        }

        if ($priceModifier > 0 && $priceModifier < $totalValue) {
            // Add price modifier (e.g. custom commission).
            $totalValue += $priceModifier;
        }

        $cartItems = array_map(
            static function (array $product) use ($loadProductCategories): CartItemInterface {
                return self::buildCartItem($product, $loadProductCategories);
            },
            $products
        );

        $totalNetValue = 0;
        $totalTaxValue = 0;

        foreach ($cartItems as $cartItem) {
            if ($cartItem->getProduct()->getNetPrice() !== null) {
                $totalNetValue += ($cartItem->getProduct()->getNetPrice() * $cartItem->getQuantity());
            }

            if ($cartItem->getProduct()->getTaxValue() !== null) {
                $totalTaxValue += ($cartItem->getProduct()->getTaxValue() * $cartItem->getQuantity());
            }
        }

        if (is_float($totalNetValue) || $totalNetValue > PHP_INT_MAX) {
            throw new \InvalidArgumentException('Total net value must be integer not greater than PHP_INT_MAX.');
        }

        if (is_float($totalTaxValue) || $totalTaxValue > PHP_INT_MAX) {
            throw new \InvalidArgumentException('Total tax value must be integer not greater than PHP_INT_MAX.');
        }

        if ($totalNetValue === 0) {
            $totalNetValue = null;
        }

        if ($totalTaxValue === 0) {
            $totalTaxValue = null;
        }

        $deliveryCost = (int) round(round($cart->getOrderTotal(true, \Cart::ONLY_SHIPPING), 2) * 100);

        /* Paid delivery defaults to no-VAT semantics (net equals gross, tax value 0, rate null); the actual net
           cost, tax value and rate are filled in below when the carrier has a tax rules group. Free delivery stays null. */
        $deliveryNetCost = $deliveryCost > 0 ? $deliveryCost : null;
        $deliveryTaxValue = $deliveryCost > 0 ? 0 : null;
        $deliveryTaxRate = null;

        if (\Validate::isLoadedObject($carrier = new \Carrier($cart->id_carrier))
            && \Carrier::getIdTaxRulesGroupByIdCarrier($cart->id_carrier) !== 0
        ) {
            $addresses = $cart->getAddressCollection();
            $deliveryAddress = $addresses[$cart->id_address_delivery] ?? null;
            $billingAddress = $addresses[$cart->id_address_invoice] ?? null;

            $deliveryNetCost = (int) round(round($cart->getOrderTotal(false, \Cart::ONLY_SHIPPING), 2) * 100);
            $deliveryTaxValue = $deliveryCost - $deliveryNetCost;

            if ($deliveryAddress !== null) {
                $deliveryTaxRate = (int) $carrier->getTaxesRate($deliveryAddress);
            } elseif ($billingAddress !== null) {
                $deliveryTaxRate = (int) $carrier->getTaxesRate($billingAddress);
            } elseif ($deliveryNetCost > 0) {
                // VAT rate is tax/net (not tax/gross); derive from net, falling back to gross only when net is 0.
                $deliveryTaxRate = (int) round($deliveryTaxValue / $deliveryNetCost * 100);
            } elseif ($deliveryCost !== 0) {
                $deliveryTaxRate = (int) round($deliveryTaxValue / $deliveryCost * 100);
            }
        }

        return new Cart(
            $totalValue,
            $totalNetValue,
            $totalTaxValue,
            $deliveryCost,
            $deliveryNetCost,
            $deliveryTaxRate,
            $deliveryTaxValue,
            $cartItems
        );
    }

    /**
     * Converts a PrestaShop order entity to ComfinoPay cart structure.
     *
     * Similar to getShopCart() but operates on an already created order instead of a cart.
     * This is useful for order status updates and processing existing orders.
     * Uses order totals directly instead of recalculating from cart.
     *
     * @param \Order $order PrestaShop order entity to convert
     * @param int $priceModifier Optional price modifier in cents (e.g., custom commission)
     * @param bool $loadProductCategories Whether to load product category names into cart items
     *
     * @return Cart ComfinoPay cart structure with order products and delivery information
     */
    public static function getShopCartFromOrder(\Order $order, int $priceModifier, bool $loadProductCategories = false): Cart
    {
        /* What the shopper pays: products, shipping and wrapping after vouchers, the same definition as the cart total
           of getShopCart(). The products-only sum left the paid shipping to the library's correction item. */
        $totalValue = (int) round(round((float) $order->total_paid_tax_incl, 2) * 100);

        if ($totalValue <= 0) {
            $totalValue = (int) round(round(
                $order->getTotalProductsWithTaxes() + (float) $order->total_shipping_tax_incl,
                2
            ) * 100);
        }

        $totalNetValue = (int) round(round($order->getTotalProductsWithoutTaxes(), 2) * 100);
        $totalTaxValue = (int) round(round($order->getTotalProductsWithTaxes(), 2) * 100) - $totalNetValue;

        if ($priceModifier > 0 && $priceModifier < $totalValue) {
            // Add price modifier (e.g. custom commission).
            $totalValue += $priceModifier;
        }

        $cartItems = array_map(
            static function (array $product) use ($loadProductCategories): CartItemInterface {
                return self::buildCartItem($product, $loadProductCategories);
            },
            $order->getCartProducts()
        );

        if ($totalNetValue === 0) {
            $totalNetValue = null;
        }

        if ($totalTaxValue === 0) {
            $totalTaxValue = null;
        }

        $deliveryCost = (int) round(round($order->total_shipping, 2) * 100);

        if ($deliveryCost === 0) {
            // Free delivery - no cost breakdown.
            $deliveryNetCost = null;
            $deliveryTaxValue = null;
            $deliveryTaxRate = null;
        } else {
            $deliveryNetCost = (int) round(round($order->total_shipping_tax_excl, 2) * 100);
            $deliveryTaxValue = $deliveryCost - $deliveryNetCost;
            /* carrier_tax_rate is already a percentage (e.g., 23.0 for 23% VAT) - the same unit used for cart items
               and the cart-level delivery rate - so it must NOT be multiplied by 100. Null when delivery is VAT-free
               (net equals gross). */
            $deliveryTaxRate = $deliveryNetCost < $deliveryCost ? (int) round($order->carrier_tax_rate) : null;
        }

        return new Cart(
            $totalValue,
            $totalNetValue,
            $totalTaxValue,
            $deliveryCost,
            $deliveryNetCost,
            $deliveryTaxRate,
            $deliveryTaxValue,
            $cartItems
        );
    }

    /**
     * Prices of one cart or order line per unit, in grosze: gross, net and tax.
     *
     * The line values already carry the product combination, the quantity discounts and the specific prices that
     * PrestaShop applied to the line: `total_wt` / `total` on cart rows, `total_price_tax_incl` /
     * `total_price_tax_excl` on order rows. Cart rules (vouchers) are on neither: they stay in the cart total.
     *
     * @param array $row Cart product row (Cart::getProducts()) or order product row (Order::getCartProducts())
     *
     * @return int[]|null [gross, net, tax] per unit, null when the row carries no usable line total
     */
    public static function getLinePrices(array $row): ?array
    {
        if (isset($row['total_price_tax_incl'], $row['total_price_tax_excl'], $row['product_quantity'])) {
            $quantity = (int) $row['product_quantity'];
            $lineGross = $row['total_price_tax_incl'];
            $lineNet = $row['total_price_tax_excl'];
        } elseif (isset($row['total_wt'], $row['total'], $row['cart_quantity'])) {
            $quantity = (int) $row['cart_quantity'];
            $lineGross = $row['total_wt'];
            $lineNet = $row['total'];
        } else {
            return null;
        }

        if ($quantity <= 0 || !is_numeric($lineGross) || !is_numeric($lineNet)) {
            return null;
        }

        $gross = (int) round(round((float) $lineGross, 2) * 100 / $quantity);
        $net = (int) round(round((float) $lineNet, 2) * 100 / $quantity);

        return [$gross, $net, $gross - $net];
    }

    /**
     * Converts a single PrestaShop product to ComfinoPay cart structure.
     *
     * Creates a minimal cart containing only one product with quantity 1.
     * This is primarily used for widget initialization on product pages
     * where the cart context is not yet available.
     *
     * @param \Product $product PrestaShop product entity to convert
     * @param bool $loadProductCategories Whether to load product category names into cart items
     *
     * @return Cart ComfinoPay cart structure with single product and no delivery costs
     */
    public static function getShopCartFromProduct(\Product $product, bool $loadProductCategories = false): Cart
    {
        $taxRate = ($product->getIdTaxRulesGroup() !== 0 ? (int) $product->getTaxesRate() : null);
        $grossPrice = (int) round(round($product->getPrice(), 2) * 100);
        $netPrice = ($taxRate !== null ? (int) round(round($product->getPrice(false), 2) * 100) : $grossPrice);
        $taxValue = ($taxRate !== null ? $grossPrice - $netPrice : 0);

        return new Cart(
            $grossPrice,
            $netPrice,
            $taxValue,
            0,
            null,
            null,
            null,
            [
                new CartItem(
                    new Product(
                        (string) (is_array($product->name) ? current($product->name) : $product->name),
                        $grossPrice,
                        (string) $product->id,
                        $loadProductCategories ? implode('→', self::getProductCategoryNames($product)) : null,
                        $product->ean13,
                        null,
                        self::getProductCategoryIds($product),
                        $netPrice,
                        $taxRate,
                        $taxValue
                    ),
                    1
                ),
            ]
        );
    }

    /**
     * Extracts customer information from PrestaShop cart and customer entities.
     *
     * Collects customer data from multiple sources (billing address, delivery address, customer record)
     * and converts it to ComfinoPay Customer structure. Handles:
     * - Customer name extraction (with fallback for missing last names).
     * - Phone number prioritization (delivery address preferred).
     * - Address parsing (street name and building number separation).
     * - Tax ID validation for Polish NIP numbers.
     * - Guest vs. registered customer detection.
     *
     * @param \Cart $cart PrestaShop cart entity containing address information
     * @param \Customer $customer PrestaShop customer entity
     * @param \Context $context PrestaShop context for country code resolution
     *
     * @return Customer ComfinoPay customer structure with complete customer and address data
     */
    public static function getShopCustomerFromCart(\Cart $cart, \Customer $customer, \Context $context): Customer
    {
        $addresses = $cart->getAddressCollection();
        $billingAddress = $addresses[$cart->id_address_invoice] ?? null;
        $deliveryAddress = $addresses[$cart->id_address_delivery] ?? null;

        if ($billingAddress === null) {
            $billingAddress = $deliveryAddress;
        }

        if ($deliveryAddress === null) {
            $deliveryAddress = $billingAddress;
        }

        if ($billingAddress === null || $deliveryAddress === null) {
            throw new \RuntimeException('Cart has no delivery or billing address.');
        }

        $phoneNumber = trim($billingAddress->phone ?? '');

        if (empty($phoneNumber)) {
            $phoneNumber = trim($billingAddress->phone_mobile ?? '');
        }

        if (!empty(trim($deliveryAddress->phone))) {
            $phoneNumber = trim($deliveryAddress->phone);
        }

        if (!empty(trim($deliveryAddress->phone_mobile))) {
            $phoneNumber = trim($deliveryAddress->phone_mobile);
        }

        if (!empty(trim($billingAddress->firstname ?? ''))) {
            // Use billing address to get customer names.
            [$firstName, $lastName] = self::prepareCustomerNames($billingAddress);
        } else {
            // Use delivery address to get customer names.
            [$firstName, $lastName] = self::prepareCustomerNames($deliveryAddress);
        }

        $billingAddressLines = $billingAddress->address1;

        if (!empty($billingAddress->address2)) {
            $billingAddressLines .= " $billingAddress->address2";
        }

        if (empty($billingAddressLines)) {
            $deliveryAddressLines = $deliveryAddress->address1;

            if (!empty($deliveryAddress->address2)) {
                $deliveryAddressLines .= " {$deliveryAddress->address2}";
            }

            $street = trim($deliveryAddressLines);
        } else {
            $street = trim($billingAddressLines);
        }

        $addressParts = explode(' ', $street);
        $buildingNumber = '';

        if (count($addressParts) > 1) {
            foreach ($addressParts as $idx => $addressPart) {
                if (preg_match('/^\d+[a-zA-Z]?$/', trim($addressPart))) {
                    $street = implode(' ', array_slice($addressParts, 0, $idx));
                    $buildingNumber = trim($addressPart);
                }
            }
        }

        $phoneNumber = self::normalizePhoneNumber($phoneNumber);
        $firstName = self::normalizeName($firstName);
        $lastName = self::normalizeName($lastName);
        $customerTaxId = preg_replace('/[\s-]+/', '', (string) ($billingAddress->vat_number ?? ''));

        return new Customer(
            $firstName,
            $lastName,
            $customer->email,
            $phoneNumber,
            \Tools::getRemoteAddr(),
            preg_match('/^[A-Z]{0,3}\d{7,}$/', $customerTaxId) ? $customerTaxId : null,
            !$customer->is_guest,
            $customer->isLogged(),
            new Address(
                $street,
                $buildingNumber,
                null,
                $deliveryAddress->postcode !== null ? trim((string) $deliveryAddress->postcode) : null,
                $deliveryAddress->city,
                (new Tools($context))->getCountryIsoCode($deliveryAddress->id_country)
            )
        );
    }

    /**
     * Removes formatting characters from a phone number and turns the "0048" prefix into "+48".
     */
    public static function normalizePhoneNumber(string $phoneNumber): string
    {
        $phoneNumber = preg_replace('/[\s().-]+/', '', trim($phoneNumber));

        if (strpos($phoneNumber, '0048') === 0) {
            $phoneNumber = '+48' . substr($phoneNumber, 4);
        }

        return $phoneNumber;
    }

    /**
     * Trims a name and collapses inner whitespace.
     */
    public static function normalizeName(string $name): string
    {
        return trim(preg_replace('/\s+/u', ' ', $name));
    }

    /**
     * Validates that the cart currency is supported by the ComfinoPay payment module.
     *
     * Checks if the cart's currency is enabled for the ComfinoPay payment method
     * by comparing the cart currency against the module's configured currencies.
     *
     * @param \Comfino $module ComfinoPay payment module instance
     * @param \Cart $cart PrestaShop cart entity to validate
     *
     * @return bool True if cart currency is supported, false otherwise
     */
    public static function checkCartCurrency(\Comfino $module, \Cart $cart): bool
    {
        $currencyOrder = new \Currency($cart->id_currency);
        $currenciesModule = $module->getCurrency($cart->id_currency);

        if (is_array($currenciesModule)) {
            foreach ($currenciesModule as $currencyModule) {
                if ((int) $currencyOrder->id === (int) $currencyModule['id_currency']) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Builds one ComfinoPay cart item from a cart or order product row.
     *
     * @param array $product Cart product row or order product row
     * @param bool $loadProductCategories Whether to load product category names into the item
     */
    private static function buildCartItem(array $product, bool $loadProductCategories): CartItemInterface
    {
        $productEntity = new \Product($product['id_product']);

        $quantity = (int) ($product['cart_quantity'] ?? $product['product_quantity'] ?? 0);
        $taxRulesGroupId = \Product::getIdTaxRulesGroupByIdProduct($product['id_product']);
        $linePrices = self::getLinePrices($product);

        if ($linePrices !== null) {
            [$grossPrice, $netPrice] = $linePrices;
        } else {
            // No usable line total: the current price of the ordered combination.
            $combinationId = isset($product['id_product_attribute']) ? (int) $product['id_product_attribute'] : null;

            $grossPrice = (int) round(round(\Product::getPriceStatic($product['id_product'], true, $combinationId), 2) * 100);
            $netPrice = (int) round(round(\Product::getPriceStatic($product['id_product'], false, $combinationId), 2) * 100);
        }

        return new CartItem(
            new Product(
                (string) ($product['name'] ?? ''),
                $grossPrice,
                (string) $product['id_product'],
                $loadProductCategories ? implode('→', self::getProductCategoryNames($productEntity)) : null,
                $product['ean13'] ?? null,
                self::getProductImageUrl($product),
                self::getProductCategoryIds($productEntity),
                $taxRulesGroupId !== 0 ? $netPrice : $grossPrice,
                $taxRulesGroupId !== 0 ? (int) $productEntity->getTaxesRate() : null,
                $taxRulesGroupId !== 0 ? $grossPrice - $netPrice : 0
            ),
            $quantity
        );
    }

    /**
     * Retrieves the full URL of the product cover image.
     *
     * Extracts the cover image URL using PrestaShop's Link class.
     * Ensures the URL uses HTTPS protocol.
     *
     * @param array $product Product data array containing 'id_product' and 'link_rewrite'
     *
     * @return string Full HTTPS URL to product cover image, or empty string if image not found
     */
    private static function getProductImageUrl(array $product): string
    {
        $linkRewrite = is_array($product['link_rewrite']) ? end($product['link_rewrite']) : $product['link_rewrite'];

        if ($linkRewrite === false) {
            return '';
        }

        $image = \Image::getCover($product['id_product']);

        if (!is_array($image) && !isset($image['id_image'])) {
            return '';
        }

        $imageUrl = (new \Link())->getImageLink($linkRewrite, $image['id_image']);

        return strpos($imageUrl, 'http') === false ? "https://$imageUrl" : $imageUrl;
    }

    /**
     * Retrieves active category IDs for a product.
     *
     * Filters product categories to include only active ones.
     * Used for category-based product filtering in ComfinoPay API.
     *
     * @param \Product $product PrestaShop product entity
     *
     * @return int[] Array of active category IDs
     */
    private static function getProductCategoryIds(\Product $product): array
    {
        $categoryIds = [];

        foreach ($product->getCategories() as $categoryId) {
            $category = new \Category($categoryId);

            if (\Validate::isLoadedObject($category) && $category->active) {
                $categoryIds[] = (int) $categoryId;
            }
        }

        return $categoryIds;
    }

    /**
     * Retrieves category names for a product.
     *
     * Returns human-readable category names filtered by product's active categories.
     * Category names are retrieved from ConfigManager's cached category tree.
     *
     * @param \Product $product PrestaShop product entity
     *
     * @return string[] Array of category names indexed by category ID
     */
    private static function getProductCategoryNames(\Product $product): array
    {
        if (($categories = ConfigManager::getAllProductCategories()) === null) {
            return [];
        }

        return array_intersect_key($categories, array_flip(self::getProductCategoryIds($product)));
    }

    /**
     * Extracts and normalizes customer first and last names from address.
     *
     * Handles edge cases where last name is missing by splitting the first name.
     * This ensures both first and last names are always available for API submission.
     *
     * @param \Address $address PrestaShop address entity
     *
     * @return array Array with two elements: [firstName, lastName]
     */
    private static function prepareCustomerNames(\Address $address): array
    {
        $firstName = trim($address->firstname ?? '');
        $lastName = trim($address->lastname ?? '');

        if (empty($lastName)) {
            $nameParts = explode(' ', $firstName);

            if (count($nameParts) > 1) {
                [$firstName, $lastName] = $nameParts;
            }
        }

        return [$firstName, $lastName];
    }
}
