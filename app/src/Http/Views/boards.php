<?php

declare(strict_types=1);

$h = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
?>
<?= $nav ?>
<main class="boards" data-boards-app data-csrf="<?= $h($csrfToken) ?>">
    <div class="boards__bar">
        <div>
            <h1>Доски</h1>
            <p class="muted">Личные доски и колонки. Изменения сохраняются через API.</p>
        </div>
        <button type="button" class="btn btn--primary" data-create-board>Новая доска</button>
    </div>

    <div class="boards__grid">
        <aside class="boards__sidebar" aria-labelledby="boards-list-title">
            <h2 class="boards__subtitle" id="boards-list-title">Мои доски</h2>
            <ul class="board-list" data-board-list></ul>
            <p class="empty" data-boards-empty hidden>Досок пока нет. Создайте первую.</p>
        </aside>

        <section class="board" data-board-panel>
            <div class="board__empty" data-board-empty>
                <h2>Выберите доску</h2>
                <p>Слева список ваших досок. Или создайте новую доску.</p>
            </div>

            <div class="board__content" data-board-content hidden>
                <header class="board__head">
                    <div>
                        <h2 data-board-title></h2>
                        <p class="muted" data-board-meta></p>
                    </div>
                    <div class="actions">
                        <button type="button" class="btn btn--ghost" data-edit-board>Редактировать</button>
                        <button type="button" class="btn btn--danger" data-delete-board>Удалить</button>
                    </div>
                </header>

                <div class="columns" data-columns></div>
                <p class="empty" data-columns-empty hidden>В доске пока нет колонок.</p>
                <button type="button" class="btn btn--primary" data-create-column>Добавить колонку</button>
            </div>
        </section>
    </div>

    <p class="status" data-status role="status" aria-live="polite"></p>

    <noscript>
        <p class="notice notice-error">Для работы с досками нужен JavaScript.</p>
    </noscript>
</main>

<dialog class="dialog" data-board-dialog aria-labelledby="board-dialog-title">
    <form class="dialog__form" method="dialog" data-board-form>
        <h1 id="board-dialog-title" data-board-dialog-title>Новая доска</h1>
        <label class="field" for="board-title-input">
            <span>Название</span>
            <input id="board-title-input" type="text" name="title" required maxlength="150" autocomplete="off" autofocus aria-describedby="board-error">
        </label>
        <p class="form-error" id="board-error" data-board-error role="alert" hidden></p>
        <menu class="dialog__actions">
            <button type="submit" class="btn btn--ghost" value="cancel" formnovalidate>Отмена</button>
            <button type="submit" class="btn btn--primary">Сохранить</button>
        </menu>
    </form>
</dialog>

<dialog class="dialog" data-column-dialog aria-labelledby="column-dialog-title">
    <form class="dialog__form" method="dialog" data-column-form>
        <h1 id="column-dialog-title" data-column-dialog-title>Новая колонка</h1>
        <label class="field" for="column-title-input">
            <span>Название</span>
            <input id="column-title-input" type="text" name="title" required maxlength="100" autocomplete="off" autofocus aria-describedby="column-error">
        </label>
        <p class="form-error" id="column-error" data-column-error role="alert" hidden></p>
        <menu class="dialog__actions">
            <button type="submit" class="btn btn--ghost" value="cancel" formnovalidate>Отмена</button>
            <button type="submit" class="btn btn--primary">Сохранить</button>
        </menu>
    </form>
</dialog>

<dialog class="dialog" data-confirm-dialog aria-labelledby="confirm-title" aria-describedby="confirm-text">
    <form class="dialog__form" method="dialog">
        <h1 id="confirm-title" data-confirm-title>Подтвердите действие</h1>
        <p id="confirm-text" data-confirm-text></p>
        <menu class="dialog__actions">
            <button type="submit" class="btn btn--ghost" value="cancel" autofocus>Отмена</button>
            <button type="submit" class="btn btn--danger" value="confirm">Удалить</button>
        </menu>
    </form>
</dialog>

<template data-board-item-template>
    <li class="board-list__item">
        <button type="button" class="board-list__button">
            <span class="board-list__title" data-title></span>
            <span class="board-list__count" data-count></span>
        </button>
    </li>
</template>

<template data-column-item-template>
    <article class="column">
        <header class="column__head">
            <h3 class="column__title" data-title></h3>
            <div class="column__actions">
                <button type="button" class="icon-btn" data-move="left" aria-label="Сдвинуть колонку влево">←</button>
                <button type="button" class="icon-btn" data-move="right" aria-label="Сдвинуть колонку вправо">→</button>
                <button type="button" class="icon-btn" data-edit-column aria-label="Переименовать колонку">✎</button>
                <button type="button" class="icon-btn icon-btn--danger" data-delete-column aria-label="Удалить колонку">×</button>
            </div>
        </header>
    </article>
</template>
