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
                    /* Общая тема: токены, рамки, кнопки, поля, таблицы, диалоги */
                    :root {
                        color-scheme: light dark;
                        --font: system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif;
                        --ink: #191b20;
                        --muted: #5d6472;
                        --paper: #f1efe9;
                        --surface: #ffffff;
                        --line: #24262c;
                        --line-soft: #c5c2b9;
                        --accent: #2f56c9;
                        --danger: #ad2a1f;
                        --ok: #1c6b38;
                        --radius: 8px;
                        --border: 2px solid var(--line);
                        --shadow: 0 2px 0 rgba(20, 22, 28, 0.14);
                    }

                    @media (prefers-color-scheme: dark) {
                        :root {
                            --ink: #e9e7e2;
                            --muted: #a6abb6;
                            --paper: #14161a;
                            --surface: #1e2126;
                            --line: #d3d6dc;
                            --line-soft: #3b3f47;
                            --accent: #93b2ff;
                            --danger: #ffa39a;
                            --ok: #86d7a0;
                            --shadow: 0 2px 0 rgba(0, 0, 0, 0.5);
                        }
                    }

                    *, *::before, *::after { box-sizing: border-box; }
                    [hidden] { display: none !important; }

                    body {
                        max-width: 1100px;
                        margin: 1.5rem auto;
                        padding: 0 1rem;
                        line-height: 1.5;
                        font-family: var(--font);
                        color: var(--ink);
                        background: var(--paper);
                    }

                    a { color: var(--accent); text-underline-offset: 0.15em; }
                    :focus-visible { outline: 3px solid var(--accent); outline-offset: 2px; }

                    nav {
                        display: flex;
                        flex-wrap: wrap;
                        align-items: center;
                        gap: 0.25rem 0.9rem;
                        padding: 0.55rem 0.85rem;
                        border: var(--border);
                        border-radius: var(--radius);
                        background: var(--surface);
                        box-shadow: var(--shadow);
                    }
                    nav a { text-decoration: none; }
                    nav a:hover { text-decoration: underline; }
                    nav form { margin: 0; }
                    nav span { margin-left: auto; color: var(--muted); font-size: 0.9rem; }
                    nav button { padding: 0.1rem 0.5rem; box-shadow: none; }

                    hr { border: 0; border-top: var(--border); margin: 0.75rem 0 1.5rem; }

                    h1 { margin: 0 0 0.5rem; }
                    h2 { margin: 1.5rem 0 0.5rem; }

                    form p { margin: 0 0 0.6rem; }
                    form label { display: block; }

                    button, input[type="submit"] {
                        font: inherit;
                        cursor: pointer;
                        padding: 0.35rem 0.8rem;
                        border: var(--border);
                        border-radius: var(--radius);
                        background: var(--surface);
                        color: var(--ink);
                        box-shadow: var(--shadow);
                    }
                    button:hover { border-color: var(--accent); background: color-mix(in oklab, var(--accent) 12%, var(--surface)); }
                    button:active { transform: translateY(1px); box-shadow: none; }
                    button[disabled] { opacity: 0.45; cursor: default; transform: none; box-shadow: none; }

                    input[type="text"], input[type="email"], input[type="password"], input[type="search"] {
                        width: 100%;
                        padding: 0.45rem 0.55rem;
                        font: inherit;
                        color: var(--ink);
                        background: var(--surface);
                        border: var(--border);
                        border-radius: var(--radius);
                    }
                    input[aria-invalid="true"] { border-color: var(--danger); }

                    table { border-collapse: collapse; width: 100%; margin: 0.5rem 0 1rem; }
                    th, td { border: 1px solid var(--line-soft); padding: 0.35rem 0.55rem; text-align: left; vertical-align: top; }
                    th { border-bottom: var(--border); background: var(--surface); }

                    dl { display: grid; grid-template-columns: max-content 1fr; gap: 0.25rem 1rem; margin: 0 0 1rem; }
                    dt { font-weight: bold; }
                    dd { margin: 0; }

                    ul { margin: 0.5rem 0 1rem; padding-left: 1.5rem; }

                    .notice {
                        margin: 0.75rem 0;
                        padding: 0.5rem 0.75rem;
                        border: var(--border);
                        border-left-width: 6px;
                        border-left-color: var(--accent);
                        border-radius: var(--radius);
                        background: var(--surface);
                    }

                    dialog {
                        padding: 1.25rem;
                        border: var(--border);
                        border-radius: calc(var(--radius) + 4px);
                        background: var(--surface);
                        color: var(--ink);
                        box-shadow: 0 18px 40px rgba(0, 0, 0, 0.28);
                    }
                    dialog::backdrop { background: rgba(12, 14, 18, 0.45); }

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
