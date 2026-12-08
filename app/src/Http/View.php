<?php

declare(strict_types=1);

namespace App\Http;

final class View
{
    public static function page(string $title, string $body, string $appName = 'Kanban', string $head = ''): string
    {
        $escapedTitle = htmlspecialchars($title . ' — ' . $appName, ENT_QUOTES, 'UTF-8');

        return <<<HTML
            <!DOCTYPE html>
            <html lang="ru">
            <head>
                <meta charset="UTF-8">
                <meta name="viewport" content="width=device-width, initial-scale=1">
                <title>{$escapedTitle}</title>
                <style>
                    /* Только раскладка: без цветов, фонов, скруглений и теней */
                    [hidden] { display: none !important; }

                    body { max-width: 1100px; margin: 1.5rem auto; padding: 0 1rem; line-height: 1.45; }

                    nav { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0.75rem; margin-bottom: 0.5rem; }
                    nav form { margin: 0; }
                    nav span { margin-left: auto; }
                    hr { margin: 0 0 1.5rem; }

                    h1 { margin: 0 0 0.5rem; }
                    h2 { margin: 1.5rem 0 0.5rem; }

                    form p { margin: 0 0 0.6rem; }
                    form label { display: block; }
                    button, input[type="submit"] { cursor: pointer; }

                    table { border-collapse: collapse; width: 100%; margin: 0.5rem 0 1rem; }
                    th, td { border: 1px solid; padding: 0.25rem 0.5rem; text-align: left; vertical-align: top; }

                    dl { display: grid; grid-template-columns: max-content 1fr; gap: 0.25rem 1rem; margin: 0 0 1rem; }
                    dt { font-weight: bold; }
                    dd { margin: 0; }

                    ul { margin: 0.5rem 0 1rem; padding-left: 1.5rem; }

                    .notice { border: 1px solid; padding: 0.4rem 0.6rem; margin: 0.75rem 0; }

                    /* Главная: диагностика в колонках, а не простыня на всю ширину */
                    h2 { break-after: avoid; }
                    table { break-inside: avoid; }

                    @media (min-width: 40rem) {
                        .home { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0 1.5rem; align-items: start; }
                        .home > section { min-width: 0; }
                        .home > section:first-child,
                        .home > section:last-child { grid-column: 1 / -1; }
                    }
                </style>{$head}
            </head>
            <body>
            HTML
            . "\n" . $body . "\n</body>\n</html>\n";
    }

    public static function nav(?string $userName, ?string $csrfToken = null): string
    {
        $links = '<a href="/">Главная</a><a href="/boards">Доски</a><a href="/dashboard">Кабинет</a><a href="/cron/status">Cron</a><a href="/about">О проекте</a>';

        if ($userName === null) {
            return '<nav>' . $links . '<a href="/login">Вход</a><a href="/register">Регистрация</a></nav><hr>';
        }

        $csrf = $csrfToken === null
            ? ''
            : '<input type="hidden" name="_csrf" value="' . htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') . '">';

        return '<nav>' . $links . '<span>Вы: ' . htmlspecialchars($userName, ENT_QUOTES, 'UTF-8') . '</span>'
            . '<form method="post" action="/logout" style="display:inline">' . $csrf
            . '<button type="submit">Выйти</button></form></nav><hr>';
    }

    public static function render(string $template, array $data = []): string
    {
        $file = __DIR__ . '/Views/' . $template . '.php';

        if (!is_file($file)) {
            throw new \RuntimeException('Шаблон не найден: ' . $template);
        }

        extract($data, EXTR_SKIP);
        ob_start();

        try {
            require $file;

            return (string) ob_get_clean();
        } catch (\Throwable $e) {
            ob_end_clean();

            throw $e;
        }
    }
}
