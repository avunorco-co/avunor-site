<?php
/**
 * ==========================================================
 * AVUNOR - Bookeo API Proxy & Payment Integration
 * Thank you for purchasing Avunor!
 * ==========================================================
 * * Instructions:
 * 1. Upload this file to your web server.
 * 2. Fill in your Bookeo and Payment Gateway keys below.
 * 3. Point your Frontend HTML to the URL of this file.
 */

header('Content-Type: application/json');

// ==========================================
// 🔧 1. SYSTEM CONFIGURATION (系統設定)
// ==========================================
define('ALLOWED_ORIGIN', '*'); // Default: allow all. Or specify 'https://your-domain.com'

header('Access-Control-Allow-Origin: ' . ALLOWED_ORIGIN);
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// ==========================================
// 🔑 2. BOOKEO API KEYS (填寫您的 Bookeo 密鑰)
// ==========================================
define('BOOKEO_SECRET_KEY', 'YOUR_BOOKEO_SECRET_KEY_HERE');
define('BOOKEO_API_KEY',    'YOUR_BOOKEO_API_KEY_HERE');
define('BOOKEO_BASE_URL',   'https://api.bookeo.com/v2');

// ==========================================
// 💳 3. PAYMENT GATEWAY KEYS (填寫您的支付網關密鑰 - 以 PesoPay 為例)
// ==========================================
define('PAYMENT_MERCHANT_ID', 'YOUR_MERCHANT_ID_HERE'); 
define('PAYMENT_SECURE_SECRET', 'YOUR_SECURE_SECRET_HERE');
define('PAYMENT_GATEWAY_URL', 'https://www.pesopay.com/b2c2/eng/payment/payForm.jsp');

// -------------------------------------------------------------------
// DO NOT EDIT BELOW THIS LINE UNLESS YOU KNOW WHAT YOU ARE DOING
// -------------------------------------------------------------------

$allowed_actions = ['slots', 'products', 'bookings', 'create_booking', 'get_payment_url', 'people_categories', 'create_hold'];
$action = $_GET['action'] ?? '';

if (!in_array($action, $allowed_actions)) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid action']);
    exit();
}

// ── GET request ──
function bookeo_get($path, $params = []) {
    $params['secretKey'] = BOOKEO_SECRET_KEY;
    $params['apiKey']    = BOOKEO_API_KEY;
    $url = BOOKEO_BASE_URL . $path . '?' . http_build_query($params);
    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL            => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);
    $response  = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error     = curl_error($ch);
    curl_close($ch);
    if ($error) return ['error' => $error, 'code' => 0];
    return ['data' => json_decode($response, true), 'code' => $http_code];
}

// ── POST request ──
function bookeo_post($path, $body = [], $query_params = []) {
    $query_params['secretKey'] = BOOKEO_SECRET_KEY;
    $query_params['apiKey']    = BOOKEO_API_KEY;
    $url = BOOKEO_BASE_URL . $path . '?' . http_build_query($query_params);
    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL            => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($body),
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);
    $response  = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error     = curl_error($ch);
    curl_close($ch);
    if ($error) return ['error' => $error, 'code' => 0];
    return ['data' => json_decode($response, true), 'code' => $http_code];
}

switch ($action) {

    case 'products':
        $result = bookeo_get('/settings/products');
        if ($result['code'] === 200) {
            $products = [];
            foreach ($result['data']['data'] ?? [] as $p) {
                $peopleCategoryId = $p['defaultRates'][0]['peopleCategoryId'] ?? 'Cadults';
                $products[] = [
                    'id'              => $p['productId'],
                    'name'            => $p['name'],
                    'minPeople'       => $p['bookingLimits'][0]['min'] ?? 1,
                    'maxPeople'       => $p['bookingLimits'][0]['max'] ?? 12,
                    'price'           => $p['defaultRates'][0]['price']['amount'] ?? 0,
                    'currency'        => $p['defaultRates'][0]['price']['currency'] ?? 'PHP',
                    'peopleCategoryId'=> $peopleCategoryId,
                ];
            }
            echo json_encode(['success' => true, 'products' => $products]);
        } else {
            echo json_encode(['error' => 'Failed to fetch products', 'detail' => $result['data']]);
        }
        break;

    case 'slots':
        $date      = $_GET['date'] ?? date('Y-m-d');
        $productId = $_GET['productId'] ?? '';
        $params = [
            'startTime' => $date . 'T00:00:00+08:00',
            'endTime'   => $date . 'T23:59:59+08:00',
        ];
        if ($productId) $params['productId'] = $productId;
        $result = bookeo_get('/availability/slots', $params);
        if ($result['code'] === 200) {
            $slots = [];
            foreach ($result['data']['data'] ?? [] as $slot) {
                $slots[] = [
                    'eventId'   => $slot['eventId'],
                    'productId' => $slot['productId'],
                    'startTime' => $slot['startTime'],
                    'endTime'   => $slot['endTime'],
                    'seats'     => $slot['numSeatsAvailable'],
                ];
            }
            echo json_encode(['success' => true, 'slots' => $slots]);
        } else {
            echo json_encode(['error' => 'Failed to fetch slots', 'detail' => $result['data']]);
        }
        break;

    case 'get_payment_url':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(['error' => 'POST required']);
            exit();
        }

        $body = json_decode(file_get_contents('php://input'), true);
        $amount = number_format((float)($body['amount'] ?? 0), 2, '.', '');
        $orderRef = $body['orderRef'] ?? '';
        $returnUrl = $body['returnUrl'] ?? 'https://your-domain.com/booking.html'; 

        if ($amount <= 0 || empty($orderRef)) {
            http_response_code(400);
            echo json_encode(['error' => 'Invalid amount or orderRef']);
            exit();
        }

        // Example Gateway Setup (PesoPay / Generic)
        $merchantId = PAYMENT_MERCHANT_ID;
        $currCode = '608'; 
        $payType = 'N'; 

        $hashString = "{$merchantId}|{$orderRef}|{$currCode}|{$amount}|{$payType}|" . PAYMENT_SECURE_SECRET;
        $secureHash = sha1($hashString);

        echo json_encode([
            'success'       => true,
            'paymentUrl'    => PAYMENT_GATEWAY_URL,
            'paymentParams' => [
                'merchantId' => $merchantId,
                'amount'     => $amount,
                'orderRef'   => $orderRef,
                'currCode'   => $currCode,
                'payType'    => $payType,
                'lang'       => 'E',
                'successUrl' => $returnUrl . '?payment=success',
                'failUrl'    => $returnUrl . '?payment=fail',
                'cancelUrl'  => $returnUrl . '?payment=cancel',
                'secureHash' => $secureHash
            ]
        ]);
        break;

    case 'create_hold':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(['error' => 'POST required']);
            exit();
        }

        $body = json_decode(file_get_contents('php://input'), true);
        $participants = $body['participants'] ?? [];
        if (empty($participants)) {
            $participants = [['peopleCategoryId' => $body['peopleCategoryId'] ?? 'Cadults', 'number' => intval($body['qty'] ?? 1)]];
        }

        $hold_payload = [
            'eventId'   => $body['eventId'],
            'productId' => $body['productId'],
            'participants' => [
                'numbers' => $participants
            ],
        ];

        $result = bookeo_post('/availability/holds', $hold_payload);

        if ($result['code'] === 201 || $result['code'] === 200) {
            echo json_encode([
                'success' => true,
                'holdId'  => $result['data']['id'] ?? '',
            ]);
        } elseif ($result['code'] === 409) {
            echo json_encode(['success' => false, 'error' => 'Slot full']);
        } else {
            echo json_encode(['success' => true, 'holdId' => 'pseudo_hold', 'debug' => $result['code']]);
        }
        break;

    case 'create_booking':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(['error' => 'POST required']);
            exit();
        }

        $body = json_decode(file_get_contents('php://input'), true);

        $required = ['eventId', 'productId', 'firstName', 'lastName', 'email', 'phone'];
        foreach ($required as $field) {
            if (empty($body[$field])) {
                http_response_code(400);
                echo json_encode(['error' => "Missing: $field"]);
                exit();
            }
        }

        $participants = $body['participants'] ?? [['peopleCategoryId' => $body['peopleCategoryId'] ?? 'Cadults', 'number' => intval($body['qty'] ?? 1)]];

        $booking_payload = [
            'eventId'   => $body['eventId'],
            'productId' => $body['productId'],
            'customer'  => [
                'firstName'    => htmlspecialchars($body['firstName'], ENT_QUOTES),
                'lastName'     => htmlspecialchars($body['lastName'], ENT_QUOTES),
                'emailAddress' => $body['email'],
                'phoneNumbers' => [['number' => $body['phone'], 'type' => 'mobile']],
            ],
            'participants' => [
                'numbers' => $participants
            ],
        ];

        if (!empty($body['promotionCode'])) {
            $booking_payload['promotionCode'] = $body['promotionCode'];
        }

        if (!empty($body['holdId']) && $body['holdId'] !== 'pseudo_hold') {
            $booking_payload['holdId'] = $body['holdId'];
        }

        $result = bookeo_post('/bookings', $booking_payload, [
            'notifyCustomer' => 'true',
            'notifyUsers'    => 'true',
            'mode'           => 'frontend',
        ]);

        if ($result['code'] === 201 || $result['code'] === 200) {
            echo json_encode([
                'success'       => true,
                'bookingNumber' => $result['data']['bookingNumber'] ?? '',
                'startTime'     => $result['data']['startTime'] ?? '',
                'productName'   => $result['data']['productName'] ?? '',
            ]);

        } else {
            http_response_code($result['code'] ?: 500);
            echo json_encode([
                'error'  => 'Booking failed',
                'code'   => $result['code'],
                'detail' => $result['data'],
            ]);
        }
        break;
}
?>