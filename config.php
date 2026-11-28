<?php

declare(strict_types=1);

if (defined('APP_BOOTSTRAPPED')) {
    return;
}
define('APP_BOOTSTRAPPED', true);

date_default_timezone_set('Asia/Jakarta');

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
            (str_starts_with($value, "'") && str_ends_with($value, "'"))) {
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

if (!defined('DB_HOST')) {
    define('DB_HOST', '127.0.0.1');
}
if (!defined('DB_NAME')) {
    define('DB_NAME', 'sanggar_tresno');
}
if (!defined('DB_USER')) {
    define('DB_USER', 'root');
}
if (!defined('DB_PASS')) {
    define('DB_PASS', '');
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

    $host = getenv('DB_HOST') ?: DB_HOST;
    $name = getenv('DB_NAME') ?: DB_NAME;
    $user = getenv('DB_USER') ?: DB_USER;
    $pass = getenv('DB_PASS') !== false ? getenv('DB_PASS') : DB_PASS;
    $port = getenv('DB_PORT') ?: DB_PORT;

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
        throw new RuntimeException('Koneksi MySQL gagal. Pastikan MySQL XAMPP aktif dan database sanggar_tresno tersedia.', 0, $e);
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
        1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun',
        7 => 'Jul', 8 => 'Agu', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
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
    $key = getenv('APP_KEY') ?: '';
    if ($key === '') {
        throw new RuntimeException('APP_KEY belum dikonfigurasi.');
    }
    return hash('sha256', $key, true);
}

function encrypt_message(string $plaintext): string
{
    $iv = random_bytes(12);
    $tag = '';
    $ciphertext = openssl_encrypt($plaintext, 'aes-256-gcm', message_key(), OPENSSL_RAW_DATA, $iv, $tag);
    if ($ciphertext === false) {
        throw new RuntimeException('Pesan gagal dienkripsi.');
    }
    return 'v1.' . base64_encode($iv . $tag . $ciphertext);
}

function decrypt_message(string $stored): string
{
    if (!str_starts_with($stored, 'v1.')) {
        return $stored;
    }
    $raw = base64_decode(substr($stored, 3), true);
    if ($raw === false || strlen($raw) < 28) {
        return '[Pesan tidak dapat dibaca]';
    }
    $plaintext = openssl_decrypt(
        substr($raw, 28),
        'aes-256-gcm',
        message_key(),
        OPENSSL_RAW_DATA,
        substr($raw, 0, 12),
        substr($raw, 12, 16)
    );
    return $plaintext === false ? '[Pesan tidak dapat dibaca]' : $plaintext;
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
