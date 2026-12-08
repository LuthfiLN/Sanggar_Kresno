<?php

declare(strict_types=1);

$autoload = __DIR__ . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';
if (is_file($autoload)) {
    require_once $autoload;
}

if (defined('APP_BOOTSTRAPPED')) {
    return;
}
define('APP_BOOTSTRAPPED', true);

date_default_timezone_set('Asia/Jakarta');

if (!function_exists('str_contains')) {
    function str_contains(string $haystack, string $needle): bool
    {
        return $needle === '' || strpos($haystack, $needle) !== false;
    }
}
if (!function_exists('str_starts_with')) {
    function str_starts_with(string $haystack, string $needle): bool
    {
        return $needle === '' || strncmp($haystack, $needle, strlen($needle)) === 0;
    }
}
if (!function_exists('str_ends_with')) {
    function str_ends_with(string $haystack, string $needle): bool
    {
        if ($needle === '') {
            return true;
        }
        $length = strlen($needle);
        return substr($haystack, -$length) === $needle;
    }
}

function load_env(string $path): void
{
    if (!is_file($path)) {
        return;
    }
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (!$lines) {
        return;
    }
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
            continue;
        }
        [$key, $value] = explode('=', $line, 2);
        $key = trim($key);
        $value = trim($value);
        if ((str_starts_with($value, '"') && str_ends_with($value, '"')) ||
            (str_starts_with($value, "'") && str_ends_with($value, "'"))
        ) {
            $value = substr($value, 1, -1);
        }
        if ($value !== '' && !array_key_exists($key, $_ENV) && !array_key_exists($key, $_SERVER)) {
            putenv($key . '=' . $value);
            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
        }
    }
}

load_env(__DIR__ . DIRECTORY_SEPARATOR . '.env');

function is_infinityfree(): bool
{
    $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? ''));
    return str_contains($host, 'fwh.is')
        || str_contains($host, 'infinityfreeapp.com')
        || str_contains($host, 'epizy.com')
        || str_contains($host, 'rf.gd');
}

if (!defined('DB_HOST')) {
    define('DB_HOST', is_infinityfree() ? 'sql211.infinityfree.com' : '127.0.0.1');
}
if (!defined('DB_NAME')) {
    define('DB_NAME', is_infinityfree() ? 'if0_43557878_db_sanggarkresno' : 'sanggar_kresno');
}
if (!defined('DB_USER')) {
    define('DB_USER', is_infinityfree() ? 'if0_43557878' : 'root');
}
if (!defined('DB_PASS')) {
    define('DB_PASS', is_infinityfree() ? 'SanggarKresno22' : '');
}
if (!defined('DB_PORT')) {
    define('DB_PORT', '3306');
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    $isSecure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => $isSecure,
    ]);
    session_start();
}

function db(): PDO
{
    static $connection;
    if ($connection instanceof PDO) {
        return $connection;
    }

    $host = env_value('DB_HOST', DB_HOST);
    $name = env_value('DB_NAME', DB_NAME);
    $user = env_value('DB_USER', DB_USER);
    $pass = env_value('DB_PASS', DB_PASS);
    $port = env_value('DB_PORT', DB_PORT);

    // Use the database hostname shown in the InfinityFree MySQL Databases panel.

    if (is_infinityfree() && $host === 'localhost') {
        $host = 'sql211.infinityfree.com';
    }

    if (is_infinityfree() && $host === '127.0.0.1') {
        $host = 'sql211.infinityfree.com';
    }

    if (is_infinityfree() && $host === '') {
        $host = 'sql211.infinityfree.com';
    }

    $dbUrl = getenv('DATABASE_URL');
    if ($dbUrl) {
        $parsed = parse_url($dbUrl);
        if ($parsed && ($parsed['scheme'] ?? '') === 'mysql') {
            $host = $parsed['host'] ?? $host;
            $port = (string) ($parsed['port'] ?? $port);
            $user = $parsed['user'] ?? $user;
            $pass = $parsed['pass'] ?? $pass;
            $name = ltrim($parsed['path'] ?? $name, '/');
        }
    }

    try {
        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ];
        if (getenv('DB_SSL') === 'true' || getenv('MYSQL_ATTR_SSL_CA')) {
            $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = false;
        }
        $connection = new PDO(
            "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4",
            $user,
            $pass,
            $options
        );
        return $connection;
    } catch (Throwable $e) {
        $detail = is_infinityfree()
            ? ' Host ' . $host . ', database ' . $name . ', user ' . $user . '. ' . $e->getMessage()
            : '';
        throw new RuntimeException('Koneksi MySQL gagal.' . $detail, 0, $e);
    }
}

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function app_url(string $path = ''): string
{
    $scriptDirectory = str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/')));
    if (basename($scriptDirectory) === 'admin') {
        $scriptDirectory = dirname($scriptDirectory);
    }
    $base = rtrim($scriptDirectory, '/');
    if ($base === '/' || $base === '.' || $base === '\\') {
        $base = '';
    }
    return $base . ($path !== '' ? '/' . ltrim($path, '/') : '');
}

function asset_url(string $path): string
{
    if (preg_match('~^https?://~i', $path)) {
        return $path;
    }
    return app_url($path);
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $submitted = $_POST['csrf_token'] ?? '';
    if (!is_string($submitted) || !hash_equals(csrf_token(), $submitted)) {
        http_response_code(419);
        exit('Sesi formulir kedaluwarsa. Muat ulang halaman, lalu coba lagi.');
    }
}

function set_flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function take_flash(): ?array
{
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $flash;
}

function payment_status_label(string $status): string
{
    return [
        'unpaid' => 'DP 50% belum dibayar',
        'dp_paid' => 'DP 50% terverifikasi',
        'paid' => 'Lunas 100%',
    ][$status] ?? ucfirst($status);
}

function rupiah(int|float|string $amount): string
{
    return 'Rp ' . number_format((float) $amount, 0, ',', '.');
}

function order_status_label(string $status): string
{
    return [
        'pending' => 'Menunggu Pembayaran',
        'processing' => 'Diproduksi',
        'shipped' => 'Dikirim',
        'completed' => 'Selesai',
        'cancelled' => 'Dibatalkan',
    ][$status] ?? ucfirst($status);
}

function order_code(int|array $order): string
{
    if (is_int($order)) {
        return sprintf('SR-%s-%03d', date('ymd'), $order);
    }
    $createdAt = !empty($order['created_at']) ? strtotime($order['created_at']) : time();
    $id = (int) ($order['id'] ?? 0);
    return sprintf('SR-%s-%03d', date('ymd', $createdAt), $id);
}

function min_preorder_datetime(): DateTimeImmutable
{
    return new DateTimeImmutable('today + 3 days');
}

function min_preorder_date(): string
{
    return min_preorder_datetime()->format('Y-m-d');
}
function indo_date(string $dateStr, bool $withDay = true): string
{
    if (!$dateStr) {
        return '-';
    }
    $timestamp = strtotime($dateStr);
    if (!$timestamp) {
        return $dateStr;
    }
    $days = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
    $months = [
        1 => 'Jan',
        2 => 'Feb',
        3 => 'Mar',
        4 => 'Apr',
        5 => 'Mei',
        6 => 'Jun',
        7 => 'Jul',
        8 => 'Agu',
        9 => 'Sep',
        10 => 'Okt',
        11 => 'Nov',
        12 => 'Des',
    ];
    $dayName = $days[(int) date('w', $timestamp)];
    $dayNum = date('d', $timestamp);
    $monthName = $months[(int) date('n', $timestamp)];
    $year = date('Y', $timestamp);
    return $withDay ? "{$dayName}, {$dayNum} {$monthName} {$year}" : "{$dayNum} {$monthName} {$year}";
}

function current_user(): ?array
{
    static $cachedUser = null;
    static $cachedId = null;

    if (empty($_SESSION['user_id'])) {
        $cachedUser = null;
        $cachedId = null;
        return null;
    }

    $id = (int) $_SESSION['user_id'];
    if ($cachedUser !== null && $cachedId === $id) {
        return $cachedUser;
    }

    $query = db()->prepare('SELECT * FROM users WHERE id = ?');
    $query->execute([$id]);
    $user = $query->fetch();
    if (!$user) {
        unset($_SESSION['user_id']);
        $cachedUser = null;
        $cachedId = null;
        return null;
    }

    $cachedId = $id;
    $cachedUser = [
        'id' => (int) ($user['id'] ?? 0),
        'name' => (string) ($user['name'] ?? ''),
        'email' => (string) ($user['email'] ?? ''),
        'phone' => (string) ($user['phone'] ?? ''),
        'role' => (string) ($user['role'] ?? 'customer'),
    ];
    return $cachedUser;
}

function require_login(): array
{
    $user = current_user();
    if (!$user) {
        header('Location: ' . app_url('login.php'));
        exit;
    }
    return $user;
}

function require_admin(): array
{
    $user = current_user();
    if (!$user) {
        header('Location: ' . app_url('login.php?role=admin'));
        exit;
    }
    if ($user['role'] !== 'admin') {
        http_response_code(403);
        exit('Halaman ini hanya untuk admin.');
    }
    return $user;
}

function message_key(): string
{
    // InfinityFree can disable putenv(), so getenv() may miss values loaded into $_ENV.
    $key = env_value('APP_KEY');
    if ($key === '') {
        throw new RuntimeException('APP_KEY belum dikonfigurasi.');
    }
    return hash('sha256', $key, true);
}

function encrypt_message(string $plaintext): string
{
    // AES-256-CBC + HMAC is supported by older InfinityFree/OpenSSL builds.
    $key = message_key();
    $ivLength = openssl_cipher_iv_length('aes-256-cbc');
    if ($ivLength === false || !function_exists('openssl_encrypt')) {
        throw new RuntimeException('OpenSSL AES-256-CBC tidak tersedia di hosting.');
    }

    $iv = random_bytes($ivLength);
    $ciphertext = openssl_encrypt($plaintext, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
    if ($ciphertext === false) {
        throw new RuntimeException('Pesan gagal dienkripsi dengan AES-256-CBC.');
    }

    $mac = hash_hmac('sha256', $iv . $ciphertext, $key, true);
    return 'v2.' . base64_encode($iv . $mac . $ciphertext);
}

function decrypt_message(string $stored): string
{
    // Pesan lama yang tersimpan tanpa enkripsi tetap ditampilkan.
    // Fungsi ini tidak boleh melempar exception karena dipanggil saat halaman dibuka.
    if (!str_starts_with($stored, 'v1.') && !str_starts_with($stored, 'v2.')) {
        return $stored;
    }

    try {
        $key = message_key();

        if (str_starts_with($stored, 'v1.')) {
            $raw = base64_decode(substr($stored, 3), true);
            if ($raw === false || strlen($raw) < 28 || !function_exists('openssl_decrypt')) {
                return '[Pesan terenkripsi tidak dapat dibaca]';
            }
            $plaintext = openssl_decrypt(
                substr($raw, 28),
                'aes-256-gcm',
                $key,
                OPENSSL_RAW_DATA,
                substr($raw, 0, 12),
                substr($raw, 12, 16)
            );
            return $plaintext === false ? '[Pesan terenkripsi tidak dapat dibaca]' : $plaintext;
        }

        $raw = base64_decode(substr($stored, 3), true);
        if ($raw === false || !function_exists('openssl_cipher_iv_length') || !function_exists('openssl_decrypt')) {
            return '[Pesan terenkripsi tidak dapat dibaca]';
        }
        $ivLength = openssl_cipher_iv_length('aes-256-cbc');
        if ($ivLength === false || strlen($raw) <= $ivLength + 32) {
            return '[Pesan terenkripsi tidak dapat dibaca]';
        }

        $iv = substr($raw, 0, $ivLength);
        $mac = substr($raw, $ivLength, 32);
        $ciphertext = substr($raw, $ivLength + 32);
        $expectedMac = hash_hmac('sha256', $iv . $ciphertext, $key, true);
        if (!hash_equals($expectedMac, $mac)) {
            return '[Pesan terenkripsi tidak dapat dibaca]';
        }

        $plaintext = openssl_decrypt($ciphertext, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
        return $plaintext === false ? '[Pesan terenkripsi tidak dapat dibaca]' : $plaintext;
    } catch (Throwable $exception) {
        error_log('Dekripsi pesan gagal: ' . $exception->getMessage());
        return '[Pesan terenkripsi tidak dapat dibaca]';
    }
}

function find_active_product(int $id): ?array
{
    $query = db()->prepare('SELECT * FROM products WHERE id = ? AND is_active = 1');
    $query->execute([$id]);
    $product = $query->fetch();
    return $product ?: null;
}

function find_active_product_stock(int $id): ?array
{
    $query = db()->prepare('SELECT id, stock FROM products WHERE id = ? AND is_active = 1');
    $query->execute([$id]);
    $product = $query->fetch();
    return $product ?: null;
}

function search_active_products(string $search, string $category): array
{
    $conditions = ['is_active = 1'];
    $parameters = [];
    if ($search !== '') {
        $conditions[] = '(name LIKE ? OR description LIKE ? OR category LIKE ?)';
        $term = '%' . $search . '%';
        array_push($parameters, $term, $term, $term);
    }
    if ($category === 'makanan') {
        $conditions[] = "(category LIKE '%kue%' OR category LIKE '%makanan%')";
    } elseif ($category === 'minuman') {
        $conditions[] = "category LIKE '%minuman%'";
    }
    $query = db()->prepare('SELECT * FROM products WHERE ' . implode(' AND ', $conditions) . ' ORDER BY created_at DESC');
    $query->execute($parameters);
    return $query->fetchAll();
}

function find_cart_products(array $ids): array
{
    if (!$ids) {
        return [];
    }
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $query = db()->prepare("SELECT id, name, price, stock, image_url, category FROM products WHERE is_active = 1 AND id IN ($placeholders)");
    $query->execute($ids);
    return $query->fetchAll();
}

function find_user_for_login(string $login): ?array
{
    $query = db()->prepare('SELECT id, password, role FROM users WHERE email = ? OR name = ? LIMIT 1');
    $query->execute([$login, $login]);
    $user = $query->fetch();
    return $user ?: null;
}

function create_customer(string $name, string $email, string $passwordHash): int
{
    $query = db()->prepare("INSERT INTO users (name, email, password, role) VALUES (?, ?, ?, 'customer')");
    $query->execute([$name, $email, $passwordHash]);
    return (int) db()->lastInsertId();
}

function list_orders_for_user(int $userId): array
{
    $query = db()->prepare('SELECT o.*, (SELECT COUNT(*) FROM order_items oi WHERE oi.order_id = o.id) AS item_count FROM orders o WHERE o.user_id = ? ORDER BY o.created_at DESC');
    $query->execute([$userId]);
    return $query->fetchAll();
}

function find_order_for_viewer(int $orderId, int $userId, string $role): ?array
{
    $query = db()->prepare('SELECT * FROM orders WHERE id = ? AND (user_id = ? OR ? = "admin")');
    $query->execute([$orderId, $userId, $role]);
    $order = $query->fetch();
    return $order ?: null;
}

function list_order_items(int $orderId): array
{
    $query = db()->prepare('SELECT product_name, price, quantity FROM order_items WHERE order_id = ? ORDER BY id');
    $query->execute([$orderId]);
    return $query->fetchAll();
}

function greeting_time(): string
{
    $hour = (int) date('H');
    if ($hour >= 4 && $hour < 11) {
        return 'Selamat pagi';
    }
    if ($hour >= 11 && $hour < 15) {
        return 'Selamat siang';
    }
    if ($hour >= 15 && $hour < 18) {
        return 'Selamat sore';
    }
    return 'Selamat malam';
}

function env_value(string $key, string $default = ''): string
{
    $value = getenv($key);
    if ($value === false || $value === '') {
        $value = $_ENV[$key] ?? $_SERVER[$key] ?? $default;
    }
    return trim((string) $value);
}

function midtrans_is_production(): bool
{
    return in_array(strtolower(env_value('PAYMENT_IS_PRODUCTION', 'false')), ['1', 'true', 'yes'], true);
}

function midtrans_server_key(): string
{
    return env_value('PAYMENT_SERVER_KEY');
}

function midtrans_client_key(): string
{
    return env_value('PAYMENT_CLIENT_KEY');
}

function midtrans_configured(): bool
{
    return midtrans_server_key() !== '' && midtrans_client_key() !== '';
}

function midtrans_api_base(): string
{
    return midtrans_is_production()
        ? 'https://app.midtrans.com'
        : 'https://app.sandbox.midtrans.com';
}

function midtrans_snap_js(): string
{
    return midtrans_is_production()
        ? 'https://app.midtrans.com/snap/snap.js'
        : 'https://app.sandbox.midtrans.com/snap/snap.js';
}

function order_amount_due(array $order): float
{
    if (($order['payment_status'] ?? '') === 'unpaid') {
        return round((float) $order['dp_amount'], 2);
    }
    $remaining = max(0, (float) $order['total'] - (float) $order['dp_amount']);
    $remaining += (float) ($order['shipping_fee'] ?? 0);
    return round($remaining, 2);
}

function midtrans_charge_key(array $order): string
{
    $kind = ($order['payment_status'] ?? '') === 'unpaid' ? 'DP' : 'LUNAS';
    return $kind . '-' . (int) round(order_amount_due($order));
}

function midtrans_order_id(array $order, ?string $attempt = null): string
{
    $suffix = $attempt ?? substr(bin2hex(random_bytes(3)), 0, 6);
    return order_code($order) . '-' . midtrans_charge_key($order) . '-' . $suffix;
}

function midtrans_snap_cache_path(int $orderId): string
{
    $dir = __DIR__ . DIRECTORY_SEPARATOR . 'storage';
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    return $dir . DIRECTORY_SEPARATOR . 'snap-' . $orderId . '.json';
}

function midtrans_cached_snap(array $order): ?array
{
    $path = midtrans_snap_cache_path((int) $order['id']);
    if (!is_file($path)) {
        return null;
    }
    $cached = json_decode((string) file_get_contents($path), true);
    if (!is_array($cached) || ($cached['charge_key'] ?? '') !== midtrans_charge_key($order)) {
        return null;
    }
    if ((int) ($cached['expires_at'] ?? 0) < time() + 120 || empty($cached['token'])) {
        return null;
    }
    return $cached;
}

function midtrans_create_snap(array $order, array $customer, bool $forceNew = false): array
{
    $cached = $forceNew ? null : midtrans_cached_snap($order);
    if ($cached !== null) {
        return $cached;
    }

    $serverKey = midtrans_server_key();
    if ($serverKey === '' || midtrans_client_key() === '') {
        throw new RuntimeException('Server Key atau Client Key Midtrans belum diisi di .env.');
    }

    $gross = (int) round(order_amount_due($order));
    if ($gross < 1) {
        throw new RuntimeException('Nominal pembayaran tidak valid.');
    }

    $isDp = ($order['payment_status'] ?? '') === 'unpaid';
    $code = order_code($order);
    if ($isDp) {
        $itemDetails = [[
            'id' => 'DP-' . (int) $order['id'],
            'price' => $gross,
            'quantity' => 1,
            'name' => 'DP 50% ' . $code,
        ]];
    } else {
        $productRemain = (int) round(max(0, (float) $order['total'] - (float) $order['dp_amount']));
        $shipping = (int) round((float) ($order['shipping_fee'] ?? 0));
        $itemDetails = [];
        if ($productRemain > 0) {
            $itemDetails[] = [
                'id' => 'LUNAS-' . (int) $order['id'],
                'price' => $productRemain,
                'quantity' => 1,
                'name' => 'Pelunasan ' . $code,
            ];
        }
        if ($shipping > 0) {
            $itemDetails[] = [
                'id' => 'ONGKIR-' . (int) $order['id'],
                'price' => $shipping,
                'quantity' => 1,
                'name' => 'Ongkir ' . $code,
            ];
        }
        $sum = 0;
        foreach ($itemDetails as $row) {
            $sum += (int) $row['price'];
        }
        if ($sum !== $gross) {
            $itemDetails = [[
                'id' => 'LUNAS-' . (int) $order['id'],
                'price' => $gross,
                'quantity' => 1,
                'name' => 'Pelunasan ' . $code,
            ]];
        }
    }

    $name = trim((string) ($customer['name'] ?? $order['recipient_name'] ?? 'Pelanggan'));
    $parts = preg_split('/\s+/', $name) ?: ['Pelanggan'];
    $first = array_shift($parts) ?: 'Pelanggan';
    $appUrl = rtrim(env_value('APP_URL', 'http://localhost/Sanggar_Kresno'), '/');

    $payload = [
        'transaction_details' => [
            'order_id' => midtrans_order_id($order),
            'gross_amount' => $gross,
        ],
        'item_details' => $itemDetails,
        'customer_details' => [
            'first_name' => $first,
            'last_name' => trim(implode(' ', $parts)),
            'email' => (string) ($customer['email'] ?? ''),
            'phone' => (string) ($order['phone'] ?? ''),
        ],
        'callbacks' => [
            'finish' => $appUrl . '/order_detail.php?id=' . (int) $order['id'],
        ],
        'expiry' => [
            'unit' => 'hours',
            'duration' => 24,
        ],
    ];

    if (!class_exists('Sawirricardo\\Midtrans\\Midtrans')) {
        throw new RuntimeException('Dependency Midtrans belum tersedia. Jalankan composer install.');
    }

    try {
        $client = \Sawirricardo\Midtrans\Midtrans::make(
            $serverKey,
            midtrans_client_key(),
            midtrans_is_production(),
            true,
            true
        );
        $snapToken = $client->snap()->create(
            new \Sawirricardo\Midtrans\Dto\TransactionDto($payload)
        );
    } catch (Throwable $exception) {
        throw new RuntimeException('Gagal membuat transaksi Midtrans: ' . $exception->getMessage(), 0, $exception);
    }

    if (!$snapToken || empty($snapToken->token)) {
        throw new RuntimeException('Midtrans tidak mengembalikan token pembayaran.');
    }
    $data = [
        'token' => (string) $snapToken->token,
        'redirect_url' => (string) ($snapToken->redirect_url ?? ''),
    ];
    $raw = json_encode($data, JSON_UNESCAPED_UNICODE);
    $data['charge_key'] = midtrans_charge_key($order);
    $data['expires_at'] = time() + (23 * 3600);

    $paymentStage = $isDp ? 'dp' : 'pelunasan';
    $paymentQuery = db()->prepare(
        "INSERT INTO payments
            (order_id, midtrans_order_id, snap_token, payment_stage, gross_amount, transaction_status, raw_response)
         VALUES (?, ?, ?, ?, ?, 'pending', ?)
         ON DUPLICATE KEY UPDATE
            order_id = VALUES(order_id),
            snap_token = VALUES(snap_token),
            payment_stage = VALUES(payment_stage),
            gross_amount = VALUES(gross_amount),
            raw_response = VALUES(raw_response)"
    );
    $paymentQuery->execute([
        (int) $order['id'],
        (string) $payload['transaction_details']['order_id'],
        (string) $data['token'],
        $paymentStage,
        $gross,
        (string) $raw,
    ]);

    file_put_contents(
        midtrans_snap_cache_path((int) $order['id']),
        json_encode($data, JSON_UNESCAPED_UNICODE)
    );
    return $data;
}

function midtrans_sync_payment_status(int $orderId): bool
{
    $pdo = db();
    $query = $pdo->prepare(
        'SELECT * FROM payments WHERE order_id = ? ORDER BY id DESC LIMIT 1'
    );
    $query->execute([$orderId]);
    $payment = $query->fetch();
    if (!$payment || empty($payment['midtrans_order_id']) || midtrans_server_key() === '') {
        return false;
    }

    if (!class_exists('Sawirricardo\\Midtrans\\Midtrans')) {
        return false;
    }

    try {
        $client = \Sawirricardo\Midtrans\Midtrans::make(
            midtrans_server_key(),
            midtrans_client_key(),
            midtrans_is_production(),
            true,
            true
        );
        $statusDto = $client->payment()->status((string) $payment['midtrans_order_id']);
        $notification = json_decode(json_encode($statusDto), true);
    } catch (Throwable) {
        return false;
    }
    if (!is_array($notification) || empty($notification['transaction_status'])) {
        return false;
    }
    $gross = (int) round((float) ($notification['gross_amount'] ?? 0));
    return apply_midtrans_payment(
        (string) ($notification['order_id'] ?? $payment['midtrans_order_id']),
        (string) $notification['transaction_status'],
        (string) ($notification['fraud_status'] ?? ''),
        $gross,
        $notification
    );
}

function midtrans_signature_valid(array $notification): bool
{
    $serverKey = midtrans_server_key();
    $given = (string) ($notification['signature_key'] ?? '');
    if ($serverKey === '' || $given === '') {
        return false;
    }
    $expected = hash(
        'sha512',
        (string) ($notification['order_id'] ?? '')
            . (string) ($notification['status_code'] ?? '')
            . (string) ($notification['gross_amount'] ?? '')
            . $serverKey
    );
    return hash_equals($expected, $given);
}

function apply_midtrans_payment(
    string $midtransOrderId,
    string $transactionStatus,
    string $fraudStatus,
    int $grossAmount,
    array $notification = []
): bool {
    $transactionStatus = strtolower(trim($transactionStatus));
    $fraudStatus = strtolower(trim($fraudStatus));

    $pdo = db();
    $query = $pdo->prepare(
        'SELECT
            p.id AS payment_id,
            p.order_id AS local_order_id,
            p.midtrans_order_id,
            p.payment_stage,
            p.gross_amount AS recorded_gross_amount,
            p.transaction_status AS recorded_transaction_status,
            o.id AS order_id,
            o.payment_status AS order_payment_status,
            o.status AS order_status
         FROM payments p
         INNER JOIN orders o ON o.id = p.order_id
         WHERE p.midtrans_order_id = ?
         LIMIT 1'
    );
    $query->execute([$midtransOrderId]);
    $payment = $query->fetch();

    if (!$payment) {
        error_log('Midtrans payment rejected: payment not found for ' . $midtransOrderId);
        return false;
    }

    $orderId = (int) $payment['local_order_id'];
    $expectedAmount = (int) round((float) $payment['recorded_gross_amount']);
    if ($expectedAmount !== $grossAmount) {
        error_log(
            'Midtrans payment rejected: gross amount mismatch for '
            . $midtransOrderId
            . ' expected=' . $expectedAmount
            . ' received=' . $grossAmount
        );
        return false;
    }

    $paymentUpdate = $pdo->prepare(
        'UPDATE payments
         SET transaction_status = ?, payment_method = ?, transaction_time = ?, raw_response = ?
         WHERE midtrans_order_id = ?'
    );
    $paymentUpdate->execute([
        $transactionStatus,
        (string) ($notification['payment_type'] ?? ''),
        !empty($notification['settlement_time'])
            ? date('Y-m-d H:i:s', strtotime((string) $notification['settlement_time']))
            : null,
        json_encode($notification, JSON_UNESCAPED_UNICODE),
        $midtransOrderId,
    ]);

    $paid = in_array($transactionStatus, ['settlement', 'capture'], true)
        && ($transactionStatus !== 'capture'
            || $fraudStatus === ''
            || $fraudStatus === 'accept');
    if (!$paid) {
        return true;
    }

    if ($payment['payment_stage'] === 'dp') {
        $update = $pdo->prepare(
            "UPDATE orders
             SET payment_status = 'dp_paid',
                 status = CASE
                     WHEN status IN ('pending', 'cancelled') THEN 'processing'
                     ELSE status
                 END
             WHERE id = ?
               AND payment_status = 'unpaid'"
        );
    } else {
        $update = $pdo->prepare(
            "UPDATE orders
             SET payment_status = 'paid',
                 status = CASE
                     WHEN status IN ('pending', 'cancelled') THEN 'processing'
                     ELSE status
                 END
             WHERE id = ?
               AND payment_status = 'dp_paid'"
        );
    }

    $update->execute([$orderId]);
    if ($update->rowCount() === 1) {
        return true;
    }

    $check = $pdo->prepare(
        'SELECT payment_status FROM orders WHERE id = ? LIMIT 1'
    );
    $check->execute([$orderId]);
    $currentStatus = $check->fetchColumn();

    return $payment['payment_stage'] === 'dp'
        ? $currentStatus === 'dp_paid' || $currentStatus === 'paid'
        : $currentStatus === 'paid';
}
