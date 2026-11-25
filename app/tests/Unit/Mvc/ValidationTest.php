<?php

declare(strict_types=1);

namespace App\Tests\Unit\Mvc;

use App\Http\Request;
use App\Mvc\Request\Parameters\EmailParameter;
use App\Mvc\Request\Parameters\IntegerParameter;
use App\Mvc\Request\Parameters\PasswordParameter;
use App\Mvc\Request\Parameters\StringParameter;
use App\Mvc\Request\Parameters\TextParameter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ValidationTest extends TestCase
{
    #[DataProvider('validStrings')]
    public function test_string_parameter_accepts_valid_value(string $value): void
    {
        $parameter = new StringParameter('title', 'Название доски', 1, 10);

        self::assertNull($parameter->validate($parameter->normalize($value)));
    }

    public static function validStrings(): array
    {
        return [
            'минимум' => ['a'],
            'максимум' => ['abcdefghij'],
            'кириллица считается по символам' => ['привет'],
        ];
    }

    #[DataProvider('invalidStrings')]
    public function test_string_parameter_rejects_invalid_value(mixed $value, string $fragment): void
    {
        $parameter = new StringParameter('title', 'Название доски', 1, 10);
        $error = (string) $parameter->validate($parameter->normalize($value));

        self::assertStringContainsString($fragment, $error);
    }

    public static function invalidStrings(): array
    {
        return [
            'пустое значение' => ['', 'обязательно'],
            'null' => [null, 'обязательно'],
            'слишком длинное' => ['abcdefghijk', 'не больше 10'],
        ];
    }

    public function test_string_parameter_trims_whitespace(): void
    {
        $parameter = new StringParameter('title', 'Название доски', 1, 10);

        self::assertSame('Доска', $parameter->normalize('  Доска  '));
    }

    public function test_optional_text_parameter_accepts_empty_value(): void
    {
        $parameter = new TextParameter('description', 'Описание');

        self::assertNull($parameter->validate($parameter->normalize('')));
        self::assertNull($parameter->validate($parameter->normalize(null)));
    }

    #[DataProvider('emails')]
    public function test_email_parameter(string $value, bool $valid): void
    {
        $parameter = new EmailParameter('email', 'Email', 1, 150);
        $error = $parameter->validate($parameter->normalize($value));

        self::assertSame($valid, $error === null, (string) $error);
    }

    public static function emails(): array
    {
        return [
            'обычный' => ['user@example.com', true],
            'верхний регистр нормализуется' => ['User@Example.COM', true],
            'без собаки' => ['user.example.com', false],
            'без домена' => ['user@', false],
        ];
    }

    public function test_email_is_lowercased(): void
    {
        $parameter = new EmailParameter('email', 'Email', 1, 150);

        self::assertSame('user@example.com', $parameter->normalize('  USER@Example.com '));
    }

    public function test_password_is_not_trimmed(): void
    {
        $parameter = new PasswordParameter('password', 'Пароль');

        self::assertSame(' secret ', $parameter->normalize(' secret '));
        self::assertStringContainsString('8', (string) $parameter->validate('short'));
    }

    #[DataProvider('integers')]
    public function test_integer_parameter(mixed $value, ?string $expectedFragment): void
    {
        $parameter = new IntegerParameter('column_id', 'Колонка', 1);
        $error = $parameter->validate($parameter->normalize($value));

        if ($expectedFragment === null) {
            self::assertNull($error);
        } else {
            self::assertStringContainsString($expectedFragment, (string) $error);
        }
    }

    public static function integers(): array
    {
        return [
            'нормальное число' => ['5', null],
            'число с пробелами' => [' 42 ', null],
            'ноль меньше минимума' => ['0', 'не меньше 1'],
            'буквы не число' => ['abc', null],
        ];
    }

    public function test_integer_parameter_normalizes_to_null_for_garbage(): void
    {
        $parameter = new IntegerParameter('column_id', 'Колонка', 1);

        self::assertSame(42, $parameter->normalize('42'));
        self::assertFalse($parameter->normalize('abc'), 'filter_var возвращает false на мусоре');
        self::assertNull($parameter->normalize(''));
    }

    public function test_request_parses_json_body(): void
    {
        $request = Request::fromGlobals(
            [
                'REQUEST_METHOD' => 'POST',
                'REQUEST_URI' => '/api/boards?page=2',
                'CONTENT_TYPE' => 'application/json',
                'HTTP_HOST' => 'localhost',
            ],
            ['page' => '2'],
            [],
            [],
            null,
            json_encode(['title' => 'Доска'], JSON_THROW_ON_ERROR),
        );

        self::assertSame('/api/boards', $request->path);
        self::assertSame('Доска', $request->input('title'));
        self::assertSame('2', $request->query('page'));
    }

    public function test_request_normalizes_path(): void
    {
        self::assertSame('/api/boards', Request::normalizePath('/api//boards/'));
        self::assertSame('/', Request::normalizePath(''));
    }
}
