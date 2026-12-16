<?php

declare(strict_types=1);

$h = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
?>
<?= $nav ?>
<main class="boards" data-boards-app data-csrf="<?= $h($csrfToken) ?>">
    <div class="boards__bar">
        <div>
            <h1>Доски</h1>
        </div>
        <button type="button" data-create-board>Новая доска</button>
    </div>

    <div class="boards__grid">
        <aside class="boards__sidebar" aria-labelledby="boards-list-title">
            <h2 id="boards-list-title">Мои доски</h2>
            <ul class="board-list" data-board-list></ul>
            <p data-boards-empty hidden>Досок пока нет. Создайте первую.</p>
        </aside>

        <section class="board" data-board-panel>
            <div data-board-empty>
                <h2>Выберите доску</h2>
                <p>Слева список ваших досок. Или создайте новую доску.</p>
            </div>

            <div data-board-content hidden>
                <header class="board__head">
                    <div>
                        <h2 data-board-title></h2>
                        <p data-board-meta></p>
                    </div>
                    <div class="actions">
                        <button type="button" data-edit-board>Редактировать</button>
                        <button type="button" data-delete-board>Удалить</button>
                    </div>
                </header>

                <div class="columns" data-columns></div>
                <p data-columns-empty hidden>В доске пока нет колонок.</p>
                <button type="button" data-create-column>Добавить колонку</button>
            </div>
        </section>
    </div>

    <p class="status" data-status role="status" aria-live="polite"></p>

    <noscript>
        <p class="notice">Для работы с досками нужен JavaScript.</p>
    </noscript>

</main>

<dialog data-board-dialog aria-labelledby="board-dialog-title">
    <form method="dialog" data-board-form>
        <h3 id="board-dialog-title" data-board-dialog-title>Новая доска</h3>
        <label class="field" for="board-title-input">
            <span>Название</span>
            <input id="board-title-input" type="text" name="title" required maxlength="150" autocomplete="off" autofocus aria-describedby="board-error">
        </label>
        <p class="form-error" id="board-error" data-board-error role="alert" hidden></p>
        <menu class="dialog__actions">
            <button type="submit" value="cancel" formnovalidate>Отмена</button>
            <button type="submit">Сохранить</button>
        </menu>
    </form>
</dialog>

<dialog data-column-dialog aria-labelledby="column-dialog-title">
    <form method="dialog" data-column-form>
        <h3 id="column-dialog-title" data-column-dialog-title>Новая колонка</h3>
        <label class="field" for="column-title-input">
            <span>Название</span>
            <input id="column-title-input" type="text" name="title" required maxlength="100" autocomplete="off" autofocus aria-describedby="column-error">
        </label>
        <p class="form-error" id="column-error" data-column-error role="alert" hidden></p>
        <menu class="dialog__actions">
            <button type="submit" value="cancel" formnovalidate>Отмена</button>
            <button type="submit">Сохранить</button>
        </menu>
    </form>
</dialog>

<dialog data-card-dialog aria-labelledby="card-dialog-title">
    <form method="dialog" data-card-form>
        <h3 id="card-dialog-title" data-card-dialog-title>Новая карточка</h3>
        <label class="field" for="card-title-input">
            <span>Название</span>
            <input id="card-title-input" type="text" name="title" required maxlength="200" autocomplete="off" autofocus aria-describedby="card-error">
        </label>
        <label class="field" for="card-description-input">
            <span>Описание</span>
            <textarea id="card-description-input" name="description" rows="3" maxlength="5000"></textarea>
        </label>
        <p class="form-error" id="card-error" data-card-error role="alert" hidden></p>
        <menu class="dialog__actions">
            <button type="submit" value="cancel" formnovalidate>Отмена</button>
            <button type="submit">Сохранить</button>
        </menu>
    </form>
</dialog>

<dialog data-confirm-dialog aria-labelledby="confirm-title" aria-describedby="confirm-text">
    <form method="dialog">
        <h3 id="confirm-title" data-confirm-title>Подтвердите действие</h3>
        <p id="confirm-text" data-confirm-text></p>
        <menu class="dialog__actions">
            <button type="submit" value="cancel" autofocus>Отмена</button>
            <button type="submit" value="confirm">Удалить</button>
        </menu>
    </form>
</dialog>

<template data-board-item-template>
    <li class="board-list__item">
        <button type="button" class="board-list__button">
            <span data-title></span>
            <span data-count></span>
        </button>
    </li>
</template>

<template data-column-item-template>
    <article class="column">
        <header class="column__head">
            <h3 class="column__title" data-title></h3>
            <div class="column__actions">
                <button type="button" data-move="left" aria-label="Сдвинуть колонку влево">←</button>
                <button type="button" data-move="right" aria-label="Сдвинуть колонку вправо">→</button>
                <button type="button" data-edit-column aria-label="Переименовать колонку">✎</button>
                <button type="button" data-delete-column aria-label="Удалить колонку">×</button>
            </div>
        </header>
        <ul class="column__cards" data-cards></ul>
        <p class="column__empty" data-cards-empty hidden>Карточек пока нет.</p>
        <button type="button" class="column__add" data-create-card>+ Карточка</button>
    </article>
</template>

<template data-card-item-template>
    <li class="card">
        <div class="card__head">
            <h4 class="card__title" data-title></h4>
            <div class="card__actions">
                <button type="button" data-move-card="left" aria-label="Перенести карточку в предыдущую колонку">←</button>
                <button type="button" data-move-card="right" aria-label="Перенести карточку в следующую колонку">→</button>
                <button type="button" data-edit-card aria-label="Редактировать карточку">✎</button>
                <button type="button" data-delete-card aria-label="Удалить карточку">×</button>
            </div>
        </div>
        <p class="card__desc" data-description></p>
    </li>
</template>
