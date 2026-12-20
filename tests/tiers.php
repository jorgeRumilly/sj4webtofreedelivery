<?php
/**
 * Local CLI test of the discount tiers message (CGO case, Black Friday 2026):
 *   - "C3" : -3 % from 300 EUR, Castex products only
 *   - "C5" : -5 % from 500 EUR, Tradilinge / Essix / Alexandre Turpault / Castex
 * php modules/sj4webtofreedelivery/tests/tiers.php
 *
 * Temporary cart rules, tiers and carts are created in the LOCAL database and removed at the end.
 * Tiers already in sj4web_payment_discount_rule are switched off during the test and restored.
 */
if (PHP_SAPI !== 'cli') {
    exit;
}
$root = dirname(__DIR__, 3);
require $root . '/config/config.inc.php';
require_once $root . '/app/AppKernel.php';
$kernel = new AppKernel('prod', false);
$kernel->boot();

$ctx = Context::getContext();
$ctx->container = $kernel->getContainer();
$ctx->currency = new Currency((int) Configuration::get('PS_CURRENCY_DEFAULT'));
$ctx->language = new Language((int) Configuration::get('PS_LANG_DEFAULT'));
$ctx->customer = new Customer();

$db = Db::getInstance();
$p = _DB_PREFIX_;
$idLang = (int) $ctx->language->id;
$pass = 0;
$fail = 0;
function check($label, $expected, $actual)
{
    global $pass, $fail;
    if ($expected === $actual) {
        ++$pass;
        echo "OK   $label\n";
    } else {
        ++$fail;
        echo "FAIL $label\n     expected " . var_export($expected, true) . "\n     got      " . var_export($actual, true) . "\n";
    }
}

const CASTEX = 6;
const OTHER_BRANDS = [3, 4, 5]; // Tradilinge, Essix, Alexandre Turpault
const CERISE = 8;               // La Cerise sur le Gâteau, not in C5

$created = ['rules' => [], 'tiers' => [], 'carts' => []];
$disabledTiers = array_map('intval', array_column($db->executeS("SELECT id_rule FROM {$p}sj4web_payment_discount_rule WHERE active = 1"), 'id_rule'));

$makeRule = function ($code, $percent, $minimum, array $brands) use ($db, $idLang, &$created) {
    $r = new CartRule();
    $r->name = [$idLang => 'TEST tofreedelivery ' . $code];
    $r->code = $code;
    $r->active = 1;
    $r->date_from = date('Y-m-d H:i:s', time() - 3600);
    $r->date_to = date('Y-m-d H:i:s', time() + 86400);
    $r->reduction_percent = $percent;
    $r->reduction_product = -2;
    $r->minimum_amount = $minimum;
    $r->product_restriction = 1;
    $r->quantity = 100;
    $r->quantity_per_user = 100;
    if (!$r->add()) {
        throw new RuntimeException('cannot create ' . $code);
    }
    $created['rules'][] = (int) $r->id;
    $db->insert('cart_rule_product_rule_group', ['id_cart_rule' => (int) $r->id, 'quantity' => 1]);
    $idGroup = (int) $db->Insert_ID();
    $db->insert('cart_rule_product_rule', ['id_product_rule_group' => $idGroup, 'type' => 'manufacturers']);
    $idRule = (int) $db->Insert_ID();
    foreach ($brands as $brand) {
        $db->insert('cart_rule_product_rule_value', ['id_product_rule' => $idRule, 'id_item' => (int) $brand]);
    }

    return (int) $r->id;
};

$makeTier = function ($code, $threshold, $trigger) use ($db, &$created) {
    $db->insert('sj4web_payment_discount_rule', [
        'id_shop' => 0, 'name' => 'TEST tofreedelivery ' . $code, 'voucher_code' => $code,
        'threshold' => $threshold, 'trigger_threshold' => $trigger,
        'allowed_modules' => 'payplug:standard', 'position' => 1, 'active' => 1,
        'message_before' => 'Plus que {amount} EUR pour {discount}', 'message_after' => 'Vous avez {discount}',
        'date_add' => date('Y-m-d H:i:s'), 'date_upd' => date('Y-m-d H:i:s'),
    ]);
    $created['tiers'][] = (int) $db->Insert_ID();
};

$makeCart = function (array $brands, array $ruleIds = []) use ($db, $ctx, $p, &$created) {
    // Direct insert: Cart::add() would fire actionCartSave (sj4web_paymentdiscount adds vouchers)
    $now = date('Y-m-d H:i:s');
    $db->insert('cart', [
        'id_shop_group' => (int) $ctx->shop->id_shop_group, 'id_shop' => (int) $ctx->shop->id,
        'id_currency' => (int) $ctx->currency->id, 'id_lang' => (int) $ctx->language->id,
        'id_customer' => 0, 'id_guest' => 0, 'id_carrier' => 0, 'id_address_delivery' => 0, 'id_address_invoice' => 0,
        'secure_key' => '', 'delivery_option' => '', 'date_add' => $now, 'date_upd' => $now,
    ]);
    $cart = new Cart((int) $db->Insert_ID());
    if (!Validate::isLoadedObject($cart)) {
        throw new RuntimeException('cannot create cart');
    }
    $created['carts'][] = (int) $cart->id;
    foreach ($brands as $brand) {
        $idProduct = (int) $db->getValue("SELECT id_product FROM {$p}product WHERE active = 1 AND id_manufacturer = " . (int) $brand . ' ORDER BY id_product');
        $db->insert('cart_product', [
            'id_cart' => (int) $cart->id, 'id_product' => $idProduct, 'id_product_attribute' => 0,
            'id_address_delivery' => 0, 'id_shop' => (int) $ctx->shop->id, 'id_customization' => 0,
            'quantity' => 1, 'date_add' => date('Y-m-d H:i:s'),
        ]);
    }
    foreach ($ruleIds as $id) {
        $db->insert('cart_cart_rule', ['id_cart' => (int) $cart->id, 'id_cart_rule' => (int) $id]);
    }

    return new Cart((int) $cart->id);
};

try {
    if ($disabledTiers) {
        $db->update('sj4web_payment_discount_rule', ['active' => 0], 'id_rule IN (' . implode(',', $disabledTiers) . ')');
    }
    $c3 = $makeRule('TESTTFDC3', 3, 300, [CASTEX]);
    $c5 = $makeRule('TESTTFDC5', 5, 500, array_merge(OTHER_BRANDS, [CASTEX]));
    $makeTier('TESTTFDC3', 300, 250);
    $makeTier('TESTTFDC5', 500, 350);

    $module = Module::getInstanceByName('sj4webtofreedelivery');
    $origFreeEnabled = (int) Configuration::get('SJ4WEB_FREE_SHIPPING_ENABLED');
    Configuration::set('SJ4WEB_FREE_SHIPPING_ENABLED', 0); // memory only: reach the tiers part
    Configuration::set('SJ4WEB_DISCOUNT_ENABLED', 1);
    Configuration::set('SJ4WEB_DISCOUNT_MIN_DISPLAY', 0);
    $method = new ReflectionMethod($module, 'getPalletMessage');
    $method->setAccessible(true);
    $message = function (Cart $cart, $total) use ($module, $method, $ctx) {
        $ctx->cart = $cart;
        Cache::clean('Cart::getCartRules_' . (int) $cart->id . '-*');
        $res = $method->invoke($module, (float) $total, [], 0.0);

        return $res ? $res['message'] : null;
    };

    // Cart without Castex: the 3 % tier must never be announced
    $noCastex = $makeCart([OTHER_BRANDS[0]]);
    check('no Castex, 200 EUR: nothing', null, $message($noCastex, 200));
    check('no Castex, 280 EUR: no 3 % promise', null, $message($noCastex, 280));
    check('no Castex, 320 EUR: nothing yet', null, $message($noCastex, 320));
    check('no Castex, 400 EUR: 5 % announced', 'Plus que 100,00 EUR pour 5%', $message($noCastex, 400));
    check('no Castex, 520 EUR, C5 not in cart: no negative amount', null, $message($noCastex, 520));

    // Cart with Castex
    $castex = $makeCart([CASTEX, OTHER_BRANDS[0]]);
    check('Castex, 280 EUR: 3 % announced', 'Plus que 20,00 EUR pour 3%', $message($castex, 280));
    check('Castex, 320 EUR, C3 not in cart: next tier 5 % not reached yet (trigger 350)', null, $message($castex, 320));
    check('Castex, 400 EUR, C3 not in cart: 5 % announced', 'Plus que 100,00 EUR pour 5%', $message($castex, 400));

    $castexWithC3 = $makeCart([CASTEX], [$c3]);
    check('Castex, 320 EUR, C3 in cart: 3 % confirmed', 'Vous avez 3%', $message($castexWithC3, 320));
    $castexWithC5 = $makeCart([CASTEX], [$c5]);
    check('Castex, 520 EUR, C5 in cart: 5 % confirmed', 'Vous avez 5%', $message($castexWithC5, 520));

    // Only La Cerise sur le Gâteau: no tier applies
    $cerise = $makeCart([CERISE]);
    check('only La Cerise, 400 EUR: nothing (no tier applies)', null, $message($cerise, 400));
    check('only La Cerise, 520 EUR: nothing', null, $message($cerise, 520));

    // Empty cart / unsaved cart
    check('empty saved cart: nothing', null, $message($makeCart([]), 400));
    check('unsaved cart: nothing', null, $message(new Cart(), 400));

    // A tier whose code does not exist any more is ignored
    $makeTier('TESTTFDMISSING', 450, 300);
    check('missing voucher code ignored, 5 % still announced', 'Plus que 100,00 EUR pour 5%', $message($noCastex, 400));

    // 2.0.2: once shipping is free, the tiers must still be shown (regression of the credit check)
    check(
        'shipping already free, 280 EUR with Castex: 3 % still announced',
        'Plus que 20,00 EUR pour 3%',
        (function () use ($module, $method, $ctx, $castex) {
            $ctx->cart = $castex;
            $res = $method->invoke($module, 280.0, [], 0.0, true);

            return $res ? $res['message'] : null;
        })()
    );
    Configuration::set('SJ4WEB_FREE_SHIPPING_ENABLED', 1);
    $freeThreshold = (float) Configuration::get('SJ4WEB_FREE_SHIPPING_THRESHOLD');
    if ($freeThreshold > 10) {
        $below = $freeThreshold - 10;
        $res = $method->invoke($module, $below, [], 0.0, false);
        check('shipping not free, below threshold: free shipping message', 'free_shipping', $res ? $res['type'] : null);
        $res = $method->invoke($module, $below, [], 0.0, true);
        check('shipping already free (credit), below threshold: no free shipping message', null, $res ? $res['type'] : null);
    }

    // Full widget path (getWidgetVariables), real cart over the free shipping threshold
    Configuration::set('SJ4WEB_FREE_SHIPPING_ENABLED', $origFreeEnabled);
    $widgetCart = null;
    foreach ($db->executeS("SELECT id_product FROM {$p}product WHERE active = 1 AND id_manufacturer = " . (int) OTHER_BRANDS[0] . ' ORDER BY id_product LIMIT 200') as $row) {
        $price = (float) Product::getPriceStatic((int) $row['id_product'], true, 0);
        if ($price < 20 || $price > 60) {
            continue;
        }
        $qty = (int) floor(430 / $price);
        $widgetCart = $makeCart([]);
        $db->insert('cart_product', [
            'id_cart' => (int) $widgetCart->id, 'id_product' => (int) $row['id_product'], 'id_product_attribute' => 0,
            'id_address_delivery' => 0, 'id_shop' => (int) $ctx->shop->id, 'id_customization' => 0,
            'quantity' => $qty, 'date_add' => date('Y-m-d H:i:s'),
        ]);
        $widgetCart = new Cart((int) $widgetCart->id);
        break;
    }
    if ($widgetCart === null) {
        check('widget: a test product between 20 and 60 EUR exists', true, false);
    } else {
        $ctx->cart = $widgetCart;
        Cache::clean('Cart::getCartRules_' . (int) $widgetCart->id . '-*');
        $total = (float) $widgetCart->getOrderTotal(true, Cart::BOTH_WITHOUT_SHIPPING);
        $shipping = (float) $widgetCart->getTotalShippingCost();
        echo "     widget cart: total $total EUR, shipping $shipping EUR\n";
        check('widget: precondition, shipping is free', true, $shipping <= 0.0);
        check('widget: precondition, total between the 5 % trigger and threshold', true, $total >= 350 && $total < 500);
        $vars = $module->getWidgetVariables('displayReassurance', []);
        check('widget, shipping free, ' . round($total) . ' EUR: 5 % announced', true, strpos((string) ($vars['discount_message'] ?? ''), 'pour 5%') !== false);
    }
} catch (Throwable $e) {
    ++$fail;
    echo 'FAIL exception: ' . $e->getMessage() . ' @' . $e->getFile() . ':' . $e->getLine() . "\n";
} finally {
    foreach ($created['carts'] as $id) {
        $db->delete('cart_cart_rule', 'id_cart = ' . (int) $id);
        $db->delete('cart_product', 'id_cart = ' . (int) $id);
        $db->delete('cart', 'id_cart = ' . (int) $id);
    }
    foreach ($created['tiers'] as $id) {
        $db->delete('sj4web_payment_discount_rule', 'id_rule = ' . (int) $id);
    }
    foreach ($created['rules'] as $id) {
        foreach ($db->executeS("SELECT id_product_rule_group FROM {$p}cart_rule_product_rule_group WHERE id_cart_rule = " . (int) $id) as $g) {
            foreach ($db->executeS("SELECT id_product_rule FROM {$p}cart_rule_product_rule WHERE id_product_rule_group = " . (int) $g['id_product_rule_group']) as $r) {
                $db->delete('cart_rule_product_rule_value', 'id_product_rule = ' . (int) $r['id_product_rule']);
            }
            $db->delete('cart_rule_product_rule', 'id_product_rule_group = ' . (int) $g['id_product_rule_group']);
        }
        $db->delete('cart_rule_product_rule_group', 'id_cart_rule = ' . (int) $id);
        (new CartRule($id))->delete();
    }
    if ($disabledTiers) {
        $db->update('sj4web_payment_discount_rule', ['active' => 1], 'id_rule IN (' . implode(',', $disabledTiers) . ')');
    }
    check('cleanup: no test cart rule left', 0, (int) $db->getValue("SELECT COUNT(*) FROM {$p}cart_rule WHERE code LIKE 'TESTTFD%'"));
    check('cleanup: original tiers restored', count($disabledTiers), (int) $db->getValue("SELECT COUNT(*) FROM {$p}sj4web_payment_discount_rule WHERE active = 1"));
}

echo "\n$pass OK, $fail FAIL\n";
exit($fail ? 1 : 0);
