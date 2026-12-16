/*
 * Данные страницы досок живут в одном сторе (./store.js): ответы сервера
 * раскладываются по состоянию, а интерфейс перерисовывается подпиской на
 * dispatch. Поэтому у доски и её колонок нет вторых копий, которые надо
 * вручную синхронизировать после каждого изменения.
 */
import {
    createStore,
    reducer,
    initialState,
    selectedBoard,
    selectedColumns,
    selectedColumnsKnown,
    columnCount,
    columnCards,
    columnCardsKnown,
} from './store.js';

(() => {
    const app = document.querySelector('[data-boards-app]');

    if (!(app instanceof HTMLElement)) {
        return;
    }

    const csrf = app.dataset.csrf || '';
    const boardList = app.querySelector('[data-board-list]');
    const boardsEmpty = app.querySelector('[data-boards-empty]');
    const boardEmpty = app.querySelector('[data-board-empty]');
    const boardContent = app.querySelector('[data-board-content]');
    const boardTitle = app.querySelector('[data-board-title]');
    const boardMeta = app.querySelector('[data-board-meta]');
    const columnsContainer = app.querySelector('[data-columns]');
    const columnsEmpty = app.querySelector('[data-columns-empty]');
    const status = app.querySelector('[data-status]');

    const boardDialog = document.querySelector('[data-board-dialog]');
    const boardForm = document.querySelector('[data-board-form]');
    const boardDialogTitle = document.querySelector('[data-board-dialog-title]');
    const boardError = document.querySelector('[data-board-error]');

    const columnDialog = document.querySelector('[data-column-dialog]');
    const columnForm = document.querySelector('[data-column-form]');
    const columnDialogTitle = document.querySelector('[data-column-dialog-title]');
    const columnError = document.querySelector('[data-column-error]');

    const cardDialog = document.querySelector('[data-card-dialog]');
    const cardForm = document.querySelector('[data-card-form]');
    const cardDialogTitle = document.querySelector('[data-card-dialog-title]');
    const cardError = document.querySelector('[data-card-error]');

    const confirmDialog = document.querySelector('[data-confirm-dialog]');
    const confirmTitle = document.querySelector('[data-confirm-title]');
    const confirmText = document.querySelector('[data-confirm-text]');

    const boardTemplate = document.querySelector('[data-board-item-template]');
    const columnTemplate = document.querySelector('[data-column-item-template]');
    const cardTemplate = document.querySelector('[data-card-item-template]');

    const store = createStore(reducer, {
        ...initialState,
        boardId: requestedBoardId(),
    });

    const state = () => store.getState();

    let boardMode = 'create';
    let editingColumnId = null;
    let editingCardId = null;
    let cardColumnId = null;
    let statusTimer = null;
    let positionsRequest = 0;

    class ApiError extends Error {
        constructor(message, status = 0, errors = []) {
            super(message);
            this.status = status;
            this.errors = errors;
        }
    }

    const messageOf = (error) => (error instanceof ApiError ? error.message : 'Не удалось связаться с сервером.');

    const post = (path, payload = {}) => api(path, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload),
    });

    async function api(path, options = {}) {
        const headers = new Headers(options.headers || {});
        headers.set('Accept', 'application/json');

        if (csrf !== '') {
            headers.set('X-CSRF-Token', csrf);
        }

        const response = await fetch('/api' + path, {
            ...options,
            credentials: 'same-origin',
            headers,
        });

        if (response.status === 401) {
            const next = encodeURIComponent(location.pathname + location.search);
            location.assign('/login?next=' + next);

            throw new ApiError('Требуется авторизация.', 401);
        }

        const type = response.headers.get('content-type') || '';
        const data = type.includes('application/json') ? await response.json().catch(() => null) : null;

        if (!response.ok) {
            const message = data?.errors?.[0]
                || (data?.error === 'csrf_token_mismatch' ? 'Сессия устарела. Обновите страницу.' : data?.error)
                || 'Ошибка запроса (' + response.status + ').';

            throw new ApiError(message, response.status, Array.isArray(data?.errors) ? data.errors : []);
        }

        return data;
    }

    function requestedBoardId() {
        const requested = Number(new URLSearchParams(location.search).get('board'));

        return Number.isInteger(requested) && requested > 0 ? requested : null;
    }

    function setStatus(message, kind = '') {
        store.dispatch({ type: 'status/set', message, kind });

        window.clearTimeout(statusTimer);

        if (message !== '') {
            statusTimer = window.setTimeout(() => {
                store.dispatch({ type: 'status/set', message: '' });
            }, 4500);
        }
    }

    function showFormError(element, message, control = null) {
        element.textContent = message;
        element.hidden = message === '';

        if (control !== null) {
            if (message === '') {
                control.removeAttribute('aria-invalid');
            } else {
                control.setAttribute('aria-invalid', 'true');
            }
        }
    }

    function columnWord(count) {
        if (count % 10 === 1 && count % 100 !== 11) {
            return 'колонка';
        }

        if ([2, 3, 4].includes(count % 10) && ![12, 13, 14].includes(count % 100)) {
            return 'колонки';
        }

        return 'колонок';
    }

    function updateUrl() {
        const url = new URL(location.href);

        if (state().boardId === null) {
            url.searchParams.delete('board');
        } else {
            url.searchParams.set('board', String(state().boardId));
        }

        history.replaceState(null, '', url);
    }

    /* ——— Рендер: чистая функция от состояния ——— */

    function renderBoards() {
        const activeId = document.activeElement?.closest?.('[data-board-id]')?.dataset.boardId ?? null;
        boardList.replaceChildren();

        for (const board of state().boards) {
            const item = boardTemplate.content.firstElementChild.cloneNode(true);
            const button = item.querySelector('button');

            item.querySelector('[data-title]').textContent = board.title;
            item.querySelector('[data-count]').textContent = String(columnCount(state(), board));
            button.dataset.boardId = String(board.id);
            button.setAttribute('aria-current', String(board.id === state().boardId));
            boardList.append(item);
        }

        boardsEmpty.hidden = state().boards.length > 0;

        if (activeId !== null && boardList.querySelector('[data-board-id="' + activeId + '"]') !== null) {
            boardList.querySelector('[data-board-id="' + activeId + '"]').focus();
        }
    }

    function renderBoard() {
        const board = selectedBoard(state());

        boardEmpty.hidden = board !== null;
        boardContent.hidden = board === null;

        if (board === null) {
            boardTitle.textContent = '';
            boardMeta.textContent = '';

            return;
        }

        const columns = selectedColumns(state());

        boardTitle.textContent = board.title;

        if (selectedColumnsKnown(state())) {
            boardMeta.textContent = columns.length + ' ' + columnWord(columns.length);
        } else {
            boardMeta.textContent = '';
        }
    }

    function renderColumns() {
        // Перерисовка заменяет узлы, поэтому запоминаем фокус внутри колонок:
        // доска пересобирается после каждого dispatch, в том числе после сервера.
        const focused = document.activeElement?.closest?.('[data-column-id] button') ?? null;
        const focusKey = focused === null
            ? null
            : {
                columnId: focused.closest('[data-column-id]').dataset.columnId,
                label: focused.getAttribute('aria-label'),
            };

        const columns = selectedColumns(state());

        columnsContainer.replaceChildren();
        columnsEmpty.hidden = !selectedColumnsKnown(state()) || columns.length > 0;

        columns.forEach((column, index) => {
            const item = columnTemplate.content.firstElementChild.cloneNode(true);

            item.dataset.columnId = String(column.id);
            item.querySelector('[data-title]').textContent = column.title;
            item.querySelector('[data-move="left"]').disabled = index === 0;
            item.querySelector('[data-move="right"]').disabled = index === columns.length - 1;

            const cardsList = item.querySelector('[data-cards]');
            const cardsEmpty = item.querySelector('[data-cards-empty]');
            const cards = columnCards(state(), column.id);
            const known = columnCardsKnown(state(), column.id);

            cards.forEach((card, cardIndex) => {
                const cardItem = cardTemplate.content.firstElementChild.cloneNode(true);

                cardItem.dataset.cardId = String(card.id);
                cardItem.querySelector('[data-title]').textContent = card.title;

                const desc = cardItem.querySelector('[data-description]');
                desc.textContent = card.description || '';
                desc.hidden = !card.description;

                cardItem.querySelector('[data-move-card="left"]').disabled = index === 0;
                cardItem.querySelector('[data-move-card="right"]').disabled = index === columns.length - 1;

                cardsList.append(cardItem);
            });

            cardsEmpty.hidden = !known || cards.length > 0;

            columnsContainer.append(item);
        });

        if (focusKey !== null) {
            const item = columnsContainer.querySelector('[data-column-id="' + focusKey.columnId + '"]');
            const buttons = item === null ? [] : [...item.querySelectorAll('button')];

            (buttons.find((button) => button.getAttribute('aria-label') === focusKey.label && !button.disabled)
                ?? buttons.find((button) => !button.disabled))?.focus();
        }
    }

    function renderStatus() {
        const current = state().status;

        status.textContent = current?.message ?? '';
        status.className = 'status' + (current === null || current.kind === '' ? '' : ' is-' + current.kind);
    }

    function render() {
        renderBoards();
        renderBoard();
        renderColumns();
        renderStatus();
    }

    store.subscribe(render);

    // Адрес следует за состоянием: выбранная доска всегда и в сторе, и в URL.
    let urlBoardId = state().boardId;
    store.subscribe(() => {
        if (state().boardId !== urlBoardId) {
            urlBoardId = state().boardId;
            updateUrl();
        }
    });

    /* ——— Загрузка данных ——— */

    async function loadBoards() {
        const data = await api('/boards');
        const boards = Array.isArray(data?.boards) ? data.boards : [];

        store.dispatch({ type: 'boards/loaded', boards });
    }

    // Колонки кладутся в кэш по id доски: у выбранной доски счётчик берётся
    // из этого же кэша, поэтому после изменений хватает одного запроса.
    async function loadColumns(boardId = state().boardId, focusColumnId = null) {
        if (boardId === null) {
            return;
        }

        const data = await api('/boards/' + boardId + '/columns');

        if (state().boardId !== boardId) {
            return;
        }

        store.dispatch({
            type: 'columns/loaded',
            boardId,
            columns: Array.isArray(data?.board_columns) ? data.board_columns : [],
        });

        if (focusColumnId !== null) {
            columnsContainer
                .querySelector('[data-column-id="' + focusColumnId + '"] [data-edit-column]')
                ?.focus();
        }
    }

    async function loadCards(boardId, columnId) {
        if (boardId === null) {
            return;
        }

        const data = await api('/boards/' + boardId + '/columns/' + columnId + '/cards');

        store.dispatch({
            type: 'cards/loaded',
            columnId,
            cards: Array.isArray(data?.cards) ? data.cards : [],
        });
    }

    async function loadAllCards(boardId) {
        const columns = selectedColumns(state());

        await Promise.all(columns.map((column) => loadCards(boardId, column.id)));
    }

    async function selectBoard(boardId) {
        store.dispatch({ type: 'board/selected', boardId });

        try {
            await loadColumns(boardId);
            await loadAllCards(boardId);
        } catch (error) {
            if (error instanceof ApiError && error.status === 404) {
                store.dispatch({ type: 'board/selected', boardId: null });
                await loadBoards();
                setStatus('Доска не найдена.', 'error');

                return;
            }

            setStatus(messageOf(error), 'error');
        }
    }

    /* ——— Действия ——— */

    function openBoardDialog(board = null) {
        if (boardDialog.open) {
            return;
        }

        boardMode = board === null ? 'create' : 'edit';
        boardDialogTitle.textContent = board === null ? 'Новая доска' : 'Редактировать доску';
        boardForm.elements.title.value = board?.title || '';
        showFormError(boardError, '');
        boardDialog.showModal();
        boardForm.elements.title.focus();
        boardForm.elements.title.select();
    }

    function openColumnDialog(column = null) {
        if (columnDialog.open) {
            return;
        }

        editingColumnId = column?.id ?? null;
        columnDialogTitle.textContent = column === null ? 'Новая колонка' : 'Переименовать колонку';
        columnForm.elements.title.value = column?.title || '';
        showFormError(columnError, '');
        columnDialog.showModal();
        columnForm.elements.title.focus();
        columnForm.elements.title.select();
    }

    function openCardDialog(columnId, card = null) {
        if (cardDialog.open) {
            return;
        }

        cardColumnId = columnId;
        editingCardId = card?.id ?? null;
        cardDialogTitle.textContent = card === null ? 'Новая карточка' : 'Редактировать карточку';
        cardForm.elements.title.value = card?.title || '';
        cardForm.elements.description.value = card?.description || '';
        showFormError(cardError, '');
        cardDialog.showModal();
        cardForm.elements.title.focus();
        cardForm.elements.title.select();
    }

    function confirmAction(title, text) {
        if (confirmDialog.open) {
            confirmDialog.close('cancel');
        }

        confirmTitle.textContent = title;
        confirmText.textContent = text;
        confirmDialog.returnValue = '';

        return new Promise((resolve) => {
            confirmDialog.addEventListener('close', () => resolve(confirmDialog.returnValue === 'confirm'), { once: true });
            confirmDialog.showModal();
        });
    }

    async function savePositions() {
        const boardId = state().boardId;

        if (boardId === null) {
            return;
        }

        const positions = {};
        selectedColumns(state()).forEach((column, index) => {
            positions[column.id] = index;
        });

        const requestId = ++positionsRequest;

        try {
            const data = await post('/boards/' + boardId + '/columns/positions', { positions });

            if (requestId !== positionsRequest) {
                return;
            }

            if (Array.isArray(data?.board_columns)) {
                store.dispatch({ type: 'columns/loaded', boardId, columns: data.board_columns });
            }

            setStatus('Порядок колонок сохранён.', 'ok');
        } catch (error) {
            if (requestId !== positionsRequest) {
                return;
            }

            setStatus(messageOf(error), 'error');
            await loadColumns(boardId);
        }
    }

    function moveColumn(index, delta) {
        store.dispatch({ type: 'columns/moved', boardId: state().boardId, from: index, to: index + delta });
        void savePositions();
    }

    async function deleteBoard() {
        const board = selectedBoard(state());

        if (board === null) {
            return;
        }

        const confirmed = await confirmAction(
            'Удалить доску?',
            'Доска «' + board.title + '» и её колонки будут удалены без возможности восстановления.',
        );

        if (!confirmed) {
            return;
        }

        try {
            await post('/boards/' + board.id + '/delete');
            await loadBoards();

            const next = state().boards[0]?.id ?? null;

            if (next !== null) {
                await selectBoard(next);
            }

            setStatus('Доска удалена.', 'ok');
        } catch (error) {
            setStatus(messageOf(error), 'error');
        }
    }

    async function deleteCard(card, columnId) {
        const boardId = state().boardId;

        if (boardId === null) {
            return;
        }

        const confirmed = await confirmAction(
            'Удалить карточку?',
            'Карточка «' + card.title + '» будет удалена.',
        );

        if (!confirmed) {
            return;
        }

        try {
            await api('/cards/' + card.id, { method: 'DELETE' });
            await loadCards(boardId, columnId);
            setStatus('Карточка удалена.', 'ok');
        } catch (error) {
            setStatus(messageOf(error), 'error');
        }
    }

    async function moveCardToColumn(card, columnId, targetColumnId) {
        const boardId = state().boardId;

        if (boardId === null || columnId === targetColumnId) {
            return;
        }

        try {
            await post('/cards/' + card.id + '/move', { column_id: targetColumnId, position: 9999 });
            await loadCards(boardId, columnId);
            await loadCards(boardId, targetColumnId);
            setStatus('Карточка перенесена.', 'ok');
        } catch (error) {
            setStatus(messageOf(error), 'error');
        }
    }

    async function deleteColumn(column) {
        const boardId = state().boardId;

        if (boardId === null) {
            return;
        }

        const confirmed = await confirmAction(
            'Удалить колонку?',
            'Колонка «' + column.title + '» будет удалена.',
        );

        if (!confirmed) {
            return;
        }

        try {
            await post('/boards/' + boardId + '/columns/' + column.id + '/delete');
            await loadColumns(boardId);
            await loadAllCards(boardId);
            setStatus('Колонка удалена.', 'ok');
        } catch (error) {
            setStatus(messageOf(error), 'error');
        }
    }

    boardForm.addEventListener('submit', async (event) => {
        if (event.submitter?.value === 'cancel') {
            return;
        }

        event.preventDefault();
        const title = boardForm.elements.title.value.trim();

        if (title === '') {
            showFormError(boardError, 'Введите название доски.', boardForm.elements.title);
            boardForm.elements.title.focus();

            return;
        }

        const submit = boardForm.querySelector('button[type="submit"]:not([value="cancel"])');
        submit.disabled = true;
        showFormError(boardError, '', boardForm.elements.title);

        try {
            if (boardMode === 'create') {
                const data = await post('/boards', { title });
                const created = data?.board;

                boardDialog.close();
                await loadBoards();

                if (created?.id) {
                    await selectBoard(created.id);
                }

                setStatus('Доска создана.', 'ok');
            } else {
                await post('/boards/' + state().boardId, { title });

                boardDialog.close();
                await loadBoards();
                setStatus('Доска сохранена.', 'ok');
            }
        } catch (error) {
            showFormError(boardError, messageOf(error), boardForm.elements.title);
            boardForm.elements.title.focus();
        } finally {
            submit.disabled = false;
        }
    });

    columnForm.addEventListener('submit', async (event) => {
        if (event.submitter?.value === 'cancel') {
            return;
        }

        event.preventDefault();

        const boardId = state().boardId;

        if (boardId === null) {
            return;
        }

        const title = columnForm.elements.title.value.trim();

        if (title === '') {
            showFormError(columnError, 'Введите название колонки.', columnForm.elements.title);
            columnForm.elements.title.focus();

            return;
        }

        const submit = columnForm.querySelector('button[type="submit"]:not([value="cancel"])');
        submit.disabled = true;
        showFormError(columnError, '', columnForm.elements.title);

        try {
            let focusColumnId = editingColumnId;

            if (editingColumnId === null) {
                const data = await post('/boards/' + boardId + '/columns', { title });
                focusColumnId = data?.board_column?.id ?? null;
                setStatus('Колонка создана.', 'ok');
            } else {
                await post('/boards/' + boardId + '/columns/' + editingColumnId, { title });
                setStatus('Колонка сохранена.', 'ok');
            }

            columnDialog.close();
            await loadColumns(boardId, focusColumnId);
            await loadAllCards(boardId);
        } catch (error) {
            showFormError(columnError, messageOf(error), columnForm.elements.title);
            columnForm.elements.title.focus();
        } finally {
            submit.disabled = false;
        }
    });

    cardForm.addEventListener('submit', async (event) => {
        if (event.submitter?.value === 'cancel') {
            return;
        }

        event.preventDefault();

        const boardId = state().boardId;

        if (boardId === null || cardColumnId === null) {
            return;
        }

        const title = cardForm.elements.title.value.trim();
        const description = cardForm.elements.description.value.trim();

        if (title === '') {
            showFormError(cardError, 'Введите название карточки.', cardForm.elements.title);
            cardForm.elements.title.focus();

            return;
        }

        const submit = cardForm.querySelector('button[type="submit"]:not([value="cancel"])');
        submit.disabled = true;
        showFormError(cardError, '', cardForm.elements.title);

        const columnId = cardColumnId;

        try {
            if (editingCardId === null) {
                await post('/boards/' + boardId + '/columns/' + columnId + '/cards', { title, description });
                setStatus('Карточка создана.', 'ok');
            } else {
                await post('/cards/' + editingCardId, { title, description });
                setStatus('Карточка сохранена.', 'ok');
            }

            cardDialog.close();
            await loadCards(boardId, columnId);
        } catch (error) {
            showFormError(cardError, messageOf(error), cardForm.elements.title);
            cardForm.elements.title.focus();
        } finally {
            submit.disabled = false;
        }
    });

    boardDialog.addEventListener('close', () => showFormError(boardError, '', boardForm.elements.title));
    columnDialog.addEventListener('close', () => showFormError(columnError, '', columnForm.elements.title));
    cardDialog.addEventListener('close', () => showFormError(cardError, '', cardForm.elements.title));

    document.querySelector('[data-create-board]').addEventListener('click', () => openBoardDialog());
    document.querySelector('[data-edit-board]').addEventListener('click', () => openBoardDialog(selectedBoard(state())));
    document.querySelector('[data-delete-board]').addEventListener('click', () => void deleteBoard());
    document.querySelector('[data-create-column]').addEventListener('click', () => openColumnDialog());

    boardList.addEventListener('click', (event) => {
        const button = event.target.closest('[data-board-id]');

        if (button === null) {
            return;
        }

        void selectBoard(Number(button.dataset.boardId));
    });

    columnsContainer.addEventListener('click', (event) => {
        const button = event.target.closest('button');

        if (button === null) {
            return;
        }

        const columnItem = button.closest('[data-column-id]');

        if (columnItem === null) {
            return;
        }

        const columnId = Number(columnItem.dataset.columnId);
        const columns = selectedColumns(state());
        const index = columns.findIndex((column) => column.id === columnId);

        if (index === -1) {
            return;
        }

        const cardItem = button.closest('[data-card-id]');
        const card = cardItem === null
            ? null
            : columnCards(state(), columnId).find((item) => item.id === Number(cardItem.dataset.cardId)) ?? null;

        if (card !== null) {
            if (button.dataset.moveCard === 'left' || button.dataset.moveCard === 'right') {
                const target = columns[index + (button.dataset.moveCard === 'right' ? 1 : -1)];

                if (target !== undefined) {
                    void moveCardToColumn(card, columnId, target.id);
                }

                return;
            }

            if ('editCard' in button.dataset) {
                openCardDialog(columnId, card);

                return;
            }

            if ('deleteCard' in button.dataset) {
                void deleteCard(card, columnId);
            }

            return;
        }

        if ('createCard' in button.dataset) {
            openCardDialog(columnId);

            return;
        }

        if (button.dataset.move === 'left' || button.dataset.move === 'right') {
            moveColumn(index, button.dataset.move === 'right' ? 1 : -1);

            return;
        }

        if ('editColumn' in button.dataset) {
            openColumnDialog(columns[index]);

            return;
        }

        if ('deleteColumn' in button.dataset) {
            void deleteColumn(columns[index]);
        }
    });

    (async () => {
        try {
            await loadBoards();

            const target = state().boardId ?? state().boards[0]?.id ?? null;

            if (target !== null) {
                await selectBoard(target);
            }
        } catch (error) {
            setStatus(messageOf(error), 'error');
        }
    })();
})();
