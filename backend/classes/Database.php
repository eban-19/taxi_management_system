<?php

declare(strict_types=1);

class Database
{
    private static ?PDO $connection = null;

    public static function getConfig(): array
    {
        $envHost = getenv('DB_HOST');
        if ($envHost !== false && $envHost !== '') {
            return [
                'host' => $envHost,
                'port' => getenv('DB_PORT') ?: '3306',
                'database' => getenv('DB_NAME') ?: 'taxi_management_system',
                'username' => getenv('DB_USER') ?: 'root',
                'password' => getenv('DB_PASS') !== false ? getenv('DB_PASS') : '',
                'charset' => getenv('DB_CHARSET') ?: 'utf8mb4',
                'ssl_ca' => getenv('DB_SSL_CA') ?: null,
            ];
        }

        return require __DIR__ . '/../config/database.php';
    }

    public static function getConnection(): PDO
    {
        if (self::$connection === null) {
            $config = self::getConfig();

            $dsn = sprintf(
                'mysql:host=%s;port=%s;dbname=%s;charset=%s',
                $config['host'],
                $config['port'],
                $config['database'],
                $config['charset'] ?? 'utf8mb4'
            );

            $options = [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ];

            if (!empty($config['ssl_ca'])) {
                $options[PDO::MYSQL_ATTR_SSL_CA] = $config['ssl_ca'];
            }

            self::$connection = new PDO(
                $dsn,
                $config['username'],
                $config['password'],
                $options
            );
        }

        return self::$connection;
    }
}
