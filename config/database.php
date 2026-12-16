<?php

/**
 * Database & System Configuration
 * After-Sales Service Information System (ASSIS)
 */

date_default_timezone_set('Africa/Nairobi');

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');

    $httpsEnabled = !empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off';
    $httpsEnabled = $httpsEnabled || (int)($_SERVER['SERVER_PORT'] ?? 0) === 443;
    $productionEnvironment = strtolower((string)getenv('APP_ENV')) === 'production';
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $httpsEnabled || $productionEnvironment,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();
}

// Database Credentials (Standard XAMPP Defaults)
define('DB_HOST', getenv('DB_HOST') ?: 'localhost');
define('DB_PORT', getenv('DB_PORT') ?: '3306');
define('DB_NAME', getenv('DB_NAME') ?: 'assis_db');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') ?: '');

// Application Constants
define('APP_NAME', 'After-Sales Service Information System');
define('APP_SHORT_NAME', 'ASSIS');
define('APP_VERSION', '1.0.0');
define('CURRENCY', 'KES');
define('SESSION_IDLE_TIMEOUT', 1800);

final class DatabaseConnection
{
    private bool $transactionActive = false;

    public function __construct(private mysqli $connection) {}

    public function prepare(string $sql): DatabaseStatement
    {
        [$preparedSql, $parameterNames] = compile_named_parameters($sql);
        return new DatabaseStatement($this->connection->prepare($preparedSql), $parameterNames);
    }

    public function query(string $sql): DatabaseStatement
    {
        $result = $this->connection->query($sql);
        return new DatabaseStatement(
            null,
            [],
            $result instanceof mysqli_result ? $result : null,
            $this->connection->affected_rows
        );
    }

    public function exec(string $sql): int
    {
        $this->connection->query($sql);
        return $this->connection->affected_rows;
    }

    public function beginTransaction(): bool
    {
        $started = $this->connection->begin_transaction();
        $this->transactionActive = $started;
        return $started;
    }

    public function commit(): bool
    {
        $committed = $this->connection->commit();
        $this->transactionActive = false;
        return $committed;
    }

    public function rollBack(): bool
    {
        $rolledBack = $this->connection->rollback();
        $this->transactionActive = false;
        return $rolledBack;
    }

    public function inTransaction(): bool
    {
        return $this->transactionActive;
    }

    public function lastInsertId(): string
    {
        return (string)$this->connection->insert_id;
    }
}

final class DatabaseStatement
{
    private ?mysqli_result $result = null;

    public function __construct(
        private ?mysqli_stmt $statement,
        private array $parameterNames = [],
        ?mysqli_result $result = null,
        private int $affectedRows = 0
    ) {
        $this->result = $result;
    }

    public function execute(array $parameters = []): bool
    {
        if ($this->statement === null) {
            return $this->result !== null;
        }

        if ($this->result !== null) {
            $this->result->free();
            $this->result = null;
        }

        $values = $this->resolve_parameters($parameters);
        if ($values !== []) {
            $this->bind_parameters($values);
        }

        $executed = $this->statement->execute();
        $result = $this->statement->get_result();
        $this->result = $result instanceof mysqli_result ? $result : null;
        $this->affectedRows = $this->statement->affected_rows;
        return $executed;
    }

    public function fetch(): array|false
    {
        if ($this->result === null) {
            return false;
        }

        $row = $this->result->fetch_assoc();
        return $row ?? false;
    }

    public function fetchAll(): array
    {
        return $this->result?->fetch_all(MYSQLI_ASSOC) ?? [];
    }

    public function fetchColumn(int $column = 0): mixed
    {
        if ($this->result === null) {
            return false;
        }

        $row = $this->result->fetch_array(MYSQLI_NUM);
        return is_array($row) ? ($row[$column] ?? false) : false;
    }

    public function rowCount(): int
    {
        return $this->statement !== null ? $this->statement->affected_rows : $this->affectedRows;
    }

    private function resolve_parameters(array $parameters): array
    {
        if ($this->parameterNames === []) {
            if (count($parameters) !== $this->statement->param_count) {
                throw new InvalidArgumentException('The number of bound values does not match the query parameters.');
            }
            return array_values($parameters);
        }

        $values = [];
        foreach ($this->parameterNames as $name) {
            if (array_key_exists($name, $parameters)) {
                $values[] = $parameters[$name];
            } elseif (array_key_exists(':' . $name, $parameters)) {
                $values[] = $parameters[':' . $name];
            } else {
                throw new InvalidArgumentException('Missing value for query parameter :' . $name . '.');
            }
        }

        if (count(array_unique($this->parameterNames)) !== count($parameters)) {
            throw new InvalidArgumentException('The number of bound values does not match the query parameters.');
        }

        return $values;
    }

    private function bind_parameters(array $values): void
    {
        $types = '';
        $references = [];
        foreach ($values as $index => $value) {
            $types .= is_int($value) || is_bool($value) ? 'i' : (is_float($value) ? 'd' : 's');
            $references[$index] = &$values[$index];
        }

        $this->statement->bind_param($types, ...$references);
    }
}

/**
 * Converts named placeholders to mysqli's positional placeholders.
 *
 * @return array{string, list<string>}
 */
function compile_named_parameters(string $sql): array
{
    $compiledSql = '';
    $parameterNames = [];
    $quote = null;
    $length = strlen($sql);

    for ($index = 0; $index < $length; $index++) {
        $character = $sql[$index];

        if ($quote !== null) {
            $compiledSql .= $character;
            if ($character === '\\' && $index + 1 < $length) {
                $compiledSql .= $sql[++$index];
            } elseif ($character === $quote) {
                if ($index + 1 < $length && $sql[$index + 1] === $quote) {
                    $compiledSql .= $sql[++$index];
                } else {
                    $quote = null;
                }
            }
            continue;
        }

        if ($character === "'" || $character === '"' || $character === '`') {
            $quote = $character;
            $compiledSql .= $character;
            continue;
        }

        if ($character === '#' || ($character === '-' && substr($sql, $index, 2) === '--')) {
            while ($index < $length && $sql[$index] !== "\n") {
                $compiledSql .= $sql[$index++];
            }
            if ($index < $length) {
                $compiledSql .= $sql[$index];
            }
            continue;
        }

        if ($character === '/' && substr($sql, $index, 2) === '/*') {
            $commentEnd = strpos($sql, '*/', $index + 2);
            if ($commentEnd === false) {
                $compiledSql .= substr($sql, $index);
                break;
            }
            $compiledSql .= substr($sql, $index, $commentEnd + 2 - $index);
            $index = $commentEnd + 1;
            continue;
        }

        if (
            $character === ':' &&
            ($index === 0 || $sql[$index - 1] !== ':') &&
            preg_match('/[a-zA-Z_]/', $sql[$index + 1] ?? '') === 1
        ) {
            $name = '';
            while ($index + 1 < $length && preg_match('/[a-zA-Z0-9_]/', $sql[$index + 1]) === 1) {
                $name .= $sql[++$index];
            }
            $parameterNames[] = $name;
            $compiledSql .= '?';
            continue;
        }

        $compiledSql .= $character;
    }

    return [$compiledSql, $parameterNames];
}

/**
 * Returns a shared mysqli-backed database connection.
 */
function get_db(): DatabaseConnection
{
    static $database = null;

    if ($database !== null) {
        return $database;
    }

    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

    try {
        $connection = connect_to_database();
    } catch (mysqli_sql_exception $exception) {
        if ((int)$exception->getCode() !== 1049) {
            die('Database Connection Error: ' . htmlspecialchars($exception->getMessage()));
        }

        try {
            $connection = connect_to_database_server();
            $escapedDatabaseName = str_replace('`', '``', DB_NAME);
            $connection->query(
                'CREATE DATABASE IF NOT EXISTS `' . $escapedDatabaseName .
                    '` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'
            );
            $connection->select_db(DB_NAME);

            $schemaFile = __DIR__ . '/../database/schema.sql';
            if (file_exists($schemaFile)) {
                execute_sql_file($connection, $schemaFile);
            }
        } catch (Throwable $initException) {
            die('Automatic Database Initialization Failed: ' . htmlspecialchars($initException->getMessage()));
        }
    }

    $database = new DatabaseConnection($connection);
    return $database;
}

function connect_to_database(): mysqli
{
    $connection = mysqli_init();
    $connection->real_connect(DB_HOST, DB_USER, DB_PASS, DB_NAME, (int)DB_PORT);
    $connection->set_charset('utf8mb4');
    return $connection;
}

function connect_to_database_server(): mysqli
{
    $connection = mysqli_init();
    $connection->real_connect(DB_HOST, DB_USER, DB_PASS, null, (int)DB_PORT);
    $connection->set_charset('utf8mb4');
    return $connection;
}

/**
 * Executes a SQL file containing multiple statements.
 */
function execute_sql_file(mysqli $connection, string $filePath): void
{
    $sql = file_get_contents($filePath);
    if ($sql === false) {
        throw new RuntimeException('Unable to read database schema file.');
    }

    $sql = preg_replace('/^[ \t]*--.*(?:\R|$)/m', '', $sql);
    $queries = preg_split('/;\s*(?:\r?\n|$)/', $sql);
    foreach ($queries as $query) {
        $trimmed = trim($query);
        if ($trimmed !== '' && !preg_match('/^(CREATE\s+DATABASE|USE)\b/i', $trimmed)) {
            $connection->query($trimmed);
        }
    }
}

/**
 * Generates an absolute web URL relative to the project root.
 * @param string $path
 * @return string
 */
function base_url(string $path = ''): string
{
    // Detect subfolder relative to server document root
    $scriptDir = dirname($_SERVER['SCRIPT_NAME'] ?? '');
    // Remove subdirectories if called from subfolders (e.g. /customers, /auth)
    $cleanDir = preg_replace('#/(auth|customers|products|requests|technicians|inventory|billing|feedback|reports|users).*$#', '', $scriptDir);
    $cleanDir = rtrim($cleanDir, '/\\');
    $path = ltrim($path, '/');
    return ($cleanDir === '' ? '' : $cleanDir) . '/' . $path;
}

/**
 * Sanitizes input string for safe HTML rendering.
 */
function e(?string $value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

/**
 * Formats a numeric amount with the system currency (KES).
 */
function format_money(float|int|string|null $amount): string
{
    $num = is_numeric($amount) ? (float)$amount : 0.0;
    return number_format($num, 2) . ' ' . CURRENCY;
}

/**
 * Sets a flash message for the next request.
 */
function set_flash(string $type, string $message): void
{
    $_SESSION['flash'] = [
        'type'    => $type, // 'success', 'danger', 'warning', 'info'
        'message' => $message,
    ];
}

/**
 * Retrieves and clears flash message.
 */
function get_flash(): ?array
{
    if (isset($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

/**
 * Generates or retrieves a CSRF token.
 */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Renders a hidden CSRF input field.
 */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . csrf_token() . '">';
}

/**
 * Validates the submitted CSRF token.
 */
function verify_csrf(): bool
{
    $token = $_POST['csrf_token'] ?? '';
    return !empty($token) && hash_equals($_SESSION['csrf_token'] ?? '', $token);
}

// Include Technician assignment rules & workload helper
require_once __DIR__ . '/../includes/technicians.php';
