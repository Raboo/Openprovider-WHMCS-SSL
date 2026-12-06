<?php

namespace WHMCS\Module\Addon\OpenproviderSsl;

use Module\OpenproviderSsl\classes\ApiCall;

use WHMCS\Database\Capsule;

if (!defined("WHMCS")) {
    exit("This file cannot be accessed directly");
}


class Helper
{
    public function fetch_table_record($tableName, $conditions, $for, $columnValue = null, $order = null, $limit = null)
    {
        try {
            $query = Capsule::table($tableName);
            foreach ($conditions as $column => $value) {
                $query->where($column, $value);
            }
            if ($for == 'groupBy') {
                $query->groupBy(key($conditions));
            } elseif ($for == 'singleRowData') {
                return $query->first();
            } elseif ($for == 'countData') {
                return $query->count();
            } elseif ($for == 'deleteRow') {
                return $query->delete();
            } elseif ($for == 'singleValue') {
                return $query->value($columnValue);
            }
            if ($order) {
                $query->orderBy($order['column'], $order['direction']);
            }
            if ($limit) {
                $query->limit($limit);
            }

            return $query->get();
        } catch (\Exception $e) {
            return [
                'status' => "error",
                'description' => 'systembot wgs_fetch_table_record_systembot function: ' . $e->getMessage(),
            ];
        }
    }
    /* 
        @param $table_name = table name.
        @param $where = where condition in associative array if any.
        @param $data = data to insert/update in associative array.

    */
    public function insertUpdate($table_name = '', $where = [], $data = null)
    {
        try {
            $row = Capsule::table($table_name)->where($where)->first();
            if (is_null($row)) {
                Capsule::table($table_name)->insertGetId($data);
                return "Data has been Saved successfully!";
            } else {
                Capsule::table($table_name)->where($where)->update($data);
                return "Data has been updated successfully!";
            }
        } catch (\Illuminate\Database\QueryException $e) {
            throw new \Exception('Error in inserting/updating data: ' . $e->getMessage());
        } catch (Exception $e) {
            throw new \Exception('Error in inserting/updating data: ' . $e->getMessage());
        }
    }

    public function updateOrCreateGetId($table_name = '', $where = [], $data = null)
    {
        try {
            $row = Capsule::table($table_name)->where($where)->first();
            if (is_null($row)) {
                $productId = Capsule::table($table_name)->insertGetId($data);
                return $productId;
            } else {
                Capsule::table($table_name)->where($where)->update($data);
                return $where["id"];
            }
        } catch (\Illuminate\Database\QueryException $e) {
            throw new \Exception('Error in inserting/updating data: ' . $e->getMessage());
        } catch (Exception $e) {
            throw new \Exception('Error in inserting/updating data: ' . $e->getMessage());
        }
    }

    function sendResponse($status, $message)
    {
        $response = [
            'status' => $status,
            'message' => $message,
        ];
        echo json_encode($response);
        exit;
    }

    function createSlug($string)
    {
        $string = strtolower($string);
        $string = str_replace(' ', '-', $string);
        $string = preg_replace('/[^a-z0-9-]/', '', $string);
        $string = trim($string, '-');
        return $string;
    }

    public function insertlogDetails($response, $data = [], $action)
    {
        try {
            $logData = [
                'date' => date('Y/m/d H:i:s'),
                'module' => 'OpenProvider SSL Addon',
                'action' => $action ?? 'OpenProvider API',
                'request' => json_encode($data),
                'response' => json_encode($response),
            ];

            Capsule::table('modssl_logs')->insertGetId($logData);
        } catch (\Illuminate\Database\QueryException $e) {
            throw new \Exception('Error in inserting Log data: ' . $e->getMessage());
        } catch (Exception $e) {
            throw new \Exception('Error in inserting Log data: ' . $e->getMessage());
        }
    }

    public function clientListLogs($data)
    {
        try {
            // Set the timezone
            date_default_timezone_set('Asia/Qatar');

            // Get request data from the $data parameter
            $columnNumber = $data['order'][0]['column'];
            $ordercolumn = $data['order'][0]['dir'];
            $searchValue = $data['search']['value'];

            // Determine the column name based on the column number
            $columns = ['date', 'module', 'action', 'request', 'response'];
            $columnName = isset($columns[$columnNumber]) ? $columns[$columnNumber] : 'module';

            // Start building the query using the Capsule query builder
            $query = Capsule::table('modssl_logs');

            // Add search filters for module and action
            if ($searchValue !== '') {
                $query->where(function ($q) use ($searchValue) {
                    $q->where('module', 'LIKE', '%' . $searchValue . '%')
                        ->orWhere('action', 'LIKE', '%' . $searchValue . '%');
                });
            }

            // Get pagination details from the $data parameter
            $start = isset($data['start']) ? $data['start'] : 0;
            $length = isset($data['length']) ? $data['length'] : 10; // Default length

            // Adjust length if it's zero
            if ($length == "0") {
                $length = Capsule::table("modssl_logs")->count();
            }

            // Execute the query with ordering and limits
            $listPagesData = $query->orderBy($columnName, $ordercolumn)
                ->offset($start)
                ->limit($length)
                ->get();

            // Query for total count (without limits)
            $countTotal = Capsule::table("modssl_logs")->count();

            // Prepare data for the response
            $dataArray = [];
            foreach ($listPagesData as $log) {
                $dataArray[] = [
                    'date' => $log->date,
                    'module' => $log->module,
                    'action' => $log->action,
                    'request' => '<textarea rows="5" class="form-control">' . htmlspecialchars(print_r(json_decode($log->request, true), true)) . '</textarea>',
                    'response' => '<textarea rows="5" class="form-control">' . htmlspecialchars(print_r(json_decode($log->response, true), true)) . '</textarea>',
                    // 'request' => '<textarea rows="5" class="form-control">' . htmlspecialchars(json_encode(json_decode($log->request, true), JSON_PRETTY_PRINT)) . '</textarea>',
                    // 'response' => '<textarea rows="5" class="form-control">' . htmlspecialchars(json_encode(json_decode($log->response, true), JSON_PRETTY_PRINT)) . '</textarea>',
                ];
            }

            // Create the response array
            $response = [
                'draw' => intval($data['draw']),
                'recordsTotal' => $countTotal,
                'recordsFiltered' => $countTotal, // Adjust if implementing server-side filtering
                'data' => $dataArray,
            ];

            // Return the JSON response
            return json_encode($response);
        } catch (\Exception $e) {
            return json_encode([
                'status' => 'error',
                'description' => 'Something went wrong: ' . $e->getMessage(),
            ], JSON_UNESCAPED_SLASHES);
        }
    }

    /**
     * Extract the reseller (cost) price for every certificate period returned by
     * Openprovider. The API only returns this data when the request includes
     * with_price=true.
     *
     * @return array{currency: string|null, prices: array<int, float>}
     */
    public function getResellerPrices($product)
    {
        $prices = [];
        $currency = null;

        foreach (($product->prices ?? []) as $entry) {
            $reseller = $entry->price->reseller ?? null;

            if (empty($reseller) || !isset($reseller->price)) {
                continue;
            }

            $prices[(int) $entry->period] = (float) $reseller->price;

            if ($currency === null && !empty($reseller->currency)) {
                $currency = strtoupper($reseller->currency);
            }
        }

        ksort($prices);

        return ['currency' => $currency, 'prices' => $prices];
    }

    /**
     * Build the tblpricing values for a certificate period. Openprovider
     * prices are per certificate period (1 = one year, 2 = two years), not
     * per month, so only the billing cycle matching the certificate term is
     * priced. All other cycles are marked as not offered by updateprice().
     */
    public function productPrices($price, $period = 1)
    {
        $cycle = ((int) $period === 2) ? 'biennially' : 'annually';

        return [
            'monthly' => 0,
            'quarterly' => 0,
            'semiannually' => 0,
            'annually' => $cycle === 'annually' ? $price : 0,
            'biennially' => $cycle === 'biennially' ? $price : 0,
            'triennially' => 0,
        ];
    }

    /**
     * Exchange rates as "units of currency per 1 default currency", the same
     * convention WHMCS uses for tblcurrencies.rate. Configured currencies use
     * the shop's own rate; currencies that are not configured (for example the
     * currency Openprovider bills in) are taken from ECB and normalised to the
     * shop's default currency.
     */
    public function getCurrencyRates()
    {
        static $rates = null;

        if ($rates !== null) {
            return $rates;
        }

        $rates = [];
        $defaultCode = null;
        $currencies = Capsule::table('tblcurrencies')->get();

        foreach ($currencies as $currency) {
            $code = strtoupper($currency->code);
            $rates[$code] = (float) $currency->rate;

            if ((int) $currency->default === 1) {
                $defaultCode = $code;
            }
        }

        if ($defaultCode === null && count($currencies) > 0) {
            $defaultCode = strtoupper($currencies[0]->code);
        }

        $ecbRates = [];

        try {
            foreach (\WHMCS\Utility\CurrencyExchange::fetchCurrentRates() as $code => $rate) {
                $ecbRates[strtoupper($code)] = (float) $rate;
            }
        } catch (\Throwable $e) {
            $ecbRates = [];
        }

        // ECB publishes rates relative to EUR. Normalise them to the shop's
        // default currency before mixing them with tblcurrencies.rate.
        if ($defaultCode !== null && !empty($ecbRates[$defaultCode])) {
            foreach ($ecbRates as $code => $rate) {
                if (!isset($rates[$code])) {
                    $rates[$code] = $rate / $ecbRates[$defaultCode];
                }
            }
        }

        return $rates;
    }

    public function updateprice($productCurrency, $relid, $type, $productPrices = [], $rates = null)
    {
        $currencies = $this->fetch_table_record("tblcurrencies", [], '');

        if (!isset($currencies[0])) {
            throw new \Exception('Error: Please enable at least one currency.');
        }

        $rates = $rates ?? $this->getCurrencyRates();
        $productCurrency = strtoupper((string) $productCurrency);

        if (!isset($rates[$productCurrency]) || (float) $rates[$productCurrency] == 0.0) {
            throw new \Exception("No exchange rate available for currency {$productCurrency}.");
        }

        $cycles = ['monthly', 'quarterly', 'semiannually', 'annually', 'biennially', 'triennially'];

        foreach ($currencies as $currency) {
            $targetCurrency = strtoupper($currency->code);

            if (!isset($rates[$targetCurrency]) || (float) $rates[$targetCurrency] == 0.0) {
                throw new \Exception("No exchange rate available for currency {$targetCurrency}.");
            }

            $values = [];

            foreach ($cycles as $cycle) {
                $value = isset($productPrices[$cycle]) ? (float) $productPrices[$cycle] : 0.0;

                if ($value == 0.0) {
                    $values[$cycle] = ($type !== 'configoptions') ? '-1.00' : 0;
                    continue;
                }

                $values[$cycle] = round(
                    $value / (float) $rates[$productCurrency] * (float) $rates[$targetCurrency],
                    5
                );
            }

            $select = $this->fetch_table_record("tblpricing", ["type" => $type, "relid" => $relid, 'currency' => $currency->id], "singleRowData");

            if (empty($select)) {
                Capsule::table('tblpricing')->insertGetId([
                    'type' => $type,
                    'relid' => $relid,
                    'currency' => $currency->id,
                    'monthly' => $values['monthly'],
                    'quarterly' => $values['quarterly'],
                    'semiannually' => $values['semiannually'],
                    'annually' => $values['annually'],
                    'biennially' => $values['biennially'],
                    'triennially' => $values['triennially'],
                ]);
            } else {
                Capsule::table('tblpricing')
                    ->where("type", $type)
                    ->where("relid", $relid)
                    ->where('currency', $currency->id)
                    ->update($values);
            }
        }

        return "success";
    }
}
