<?php

$whmcspath = "";

if (file_exists(dirname(__FILE__) . "/config.php"))
    require_once dirname(__FILE__) . "/config.php";

if (!empty($whmcspath)) {
    require_once $whmcspath . "/init.php";
} else {
    require(__DIR__ . "/../init.php");
}

if (!defined("WHMCS")) {
    die("This file cannot be accessed directly");
}

use WHMCS\Database\Capsule;
use WHMCS\Module\Addon\OpenproviderSsl\Helper;
use Module\OpenproviderSsl\classes\ApiCall;

try {
    $helper = new Helper();
    $apiCall = new ApiCall();

    $baseUrl = $helper->fetch_table_record('modssl_api_setting', ['id' => '1'], 'singleValue', 'api_url');

    if (empty($baseUrl)) {
        throw new \Exception('Openprovider API URL is not configured.');
    }

    // with_price=true is required. warranty.price is the warranty amount, not
    // the certificate price; the price per period is returned in prices[].
    $response = $apiCall->get($baseUrl . '/ssl/products?with_price=true&limit=1000', [], 'Get SSL Product List');

    if (($response['httpcode'] ?? 0) != 200 || empty($response['result']->data->results)) {
        throw new \Exception('Unable to retrieve SSL products: ' . ($response['result']->desc ?? 'unknown error'));
    }

    $sslProducts = [];

    foreach ($response['result']->data->results as $sslProduct) {
        $sslProducts[(string) $sslProduct->id] = $sslProduct;
    }

    $margin = (float) Capsule::table("tbladdonmodules")
        ->where('module', 'openprovider_ssl')
        ->where('setting', 'margin')
        ->value('value');

    $rates = $helper->getCurrencyRates();

    // Include products linked by the addon (configoption8 / modssl_product_info)
    // even before the server module has been configured on them.
    $whmcsAllProducts = Capsule::table("tblproducts")
        ->where('servertype', 'openprovider_ssl')
        ->orWhereIn('id', function ($query) {
            $query->select('pid')->from('modssl_product_info');
        })
        ->get();

    foreach ($whmcsAllProducts as $product) {
        try {
            $sslPid = trim((string) ($product->configoption1 ?: $product->configoption8));

            if ($sslPid === '' || !isset($sslProducts[$sslPid])) {
                logActivity("Openprovider SSL price sync: no matching SSL product for WHMCS product {$product->id}.");
                continue;
            }

            $priceData = $helper->getResellerPrices($sslProducts[$sslPid]);
            $period = ((int) $product->configoption5 === 2) ? 2 : 1;

            if ($priceData['currency'] === null || !isset($priceData['prices'][$period])) {
                logActivity("Openprovider SSL price sync: no {$period}-year price for WHMCS product {$product->id}.");
                continue;
            }

            $netPrice = $priceData['prices'][$period];
            $price = $netPrice * (1 + $margin / 100);

            $productPrices = $helper->productPrices($price, $period);
            $helper->updateprice($priceData['currency'], $product->id, 'product', $productPrices, $rates);

            Capsule::table('tblproducts')->where('id', $product->id)->update([
                'paytype' => $price > 0 ? 'recurring' : 'free',
                'configoption10' => $netPrice . ' ' . $priceData['currency'],
            ]);
        } catch (\Throwable $e) {
            logActivity("Openprovider SSL price sync error for product {$product->id}: " . $e->getMessage());
        }
    }
} catch (\Throwable $e) {
    logActivity("Error Occur OpenproviderSsl Cron " . $e->getMessage());
}
