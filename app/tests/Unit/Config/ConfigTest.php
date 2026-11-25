<?php

declare(strict_types=1);

namespace App\Tests\Unit\Config;

use App\Config;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ConfigTest extends TestCase
{
    /** Ключ — 32 сырых байта, именно эту длину ожидает AES-256. */
    private static string $key;

    public static function setUpBeforeClass(): void
    {
        self::$key = random_bytes(32);
    }

    #[DataProvider('values')]
    public function test_value_survives_round_trip(string $value): void
    {
        $encrypted = Config::encrypt($value, self::$key);

        self::assertStringStartsWith('enc:', $encrypted);
        self::assertSame($value, Config::decrypt($encrypted, self::$key));

        if ($value !== '') {
            self::assertStringNotContainsString($value, $encrypted);
        }
    }

    public static function values(): array
    {
        return [
            'обычная строка' => ['kanban_secure_password'],
            'пустая строка' => [''],
            'utf-8' => ['пароль с кириллицей и символами !@#'],
            'длинный пароль' => [str_repeat('a', 4096)],
        ];
    }

    public function test_same_value_encrypts_differently_each_time(): void
    {
        $first = Config::encrypt('secret', self::$key);
        $second = Config::encrypt('secret', self::$key);

        self::assertNotSame($first, $second, 'у каждого значения должен быть свой nonce');
    }

    public function test_value_encrypted_with_other_key_is_rejected(): void
    {
        $encrypted = Config::encrypt('secret', random_bytes(32));

        $this->expectException(\RuntimeException::class);

        Config::decrypt($encrypted, self::$key);
    }

    public function test_tampered_payload_is_rejected(): void
    {
        $encrypted = Config::encrypt('secret', self::$key);
        $raw = base64_decode(substr($encrypted, 4), true);
        $raw[strlen($raw) - 1] = chr(ord($raw[strlen($raw) - 1]) ^ 0xFF);

        $this->expectException(\RuntimeException::class);

        Config::decrypt('enc:' . base64_encode($raw), self::$key);
    }

    public function test_payload_without_prefix_is_rejected(): void
    {
        $this->expectException(\RuntimeException::class);

        Config::decrypt('plain text', self::$key);
    }

    public function test_load_decrypts_nested_values(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'kanban-config-');
        self::assertIsString($file);

        $encrypted = Config::encrypt('db_password', self::$key);
        file_put_contents($file, '<?php return ["db" => ["password" => ' . var_export($encrypted, true) . ', "host" => "db"]];');

        // Config::load() берёт ключ из APP_KEY, а не из переменной, поэтому
        // проверяем именно эту ветку. APP_KEY задан в base64, как в .env.
        $previous = getenv('APP_KEY');
        putenv('APP_KEY=' . base64_encode(self::$key));

        try {
            Config::load($file);

            self::assertSame('db_password', Config::get('db.password'));
            self::assertSame('db', Config::get('db.host'));
            self::assertNull(Config::get('db.missing'));
        } finally {
            unlink($file);
            putenv($previous === false ? 'APP_KEY' : 'APP_KEY=' . $previous);
        }
    }

    public function test_load_fails_without_config_file(): void
    {
        $this->expectException(\RuntimeException::class);

        Config::load('/no/such/file.php');
    }
}
