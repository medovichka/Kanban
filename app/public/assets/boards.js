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

    const confirmDialog = document.querySelector('[data-confirm-dialog]');
    const confirmTitle = document.querySelector('[data-confirm-title]');
    const confirmText = document.querySelector('[data-confirm-text]');

    const boardTemplate = document.querySelector('[data-board-item-template]');
    const columnTemplate = document.querySelector('[data-column-item-template]');

    let boards = [];
    let columns = [];
    let boardId = null;
    let boardMode = 'create';
    let editingColumnId = null;
    let statusTimer = null;
    let positionsRequest = 0;

    class ApiError extends Error {
        constructor(message, status = 0, errors = []) {
            super(message);
            this.status = status;
            this.errors = errors;
        }
    }

    const currentBoard = () => boards.find((board) => board.id === boardId) || null;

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

    function setStatus(message, kind = '') {
        status.textContent = message;
        status.className = 'status' + (kind === '' ? '' : ' is-' + kind);

        window.clearTimeout(statusTimer);

        if (message !== '') {
            statusTimer = window.setTimeout(() => {
                status.textContent = '';
                status.className = 'status';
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

        if (boardId === null) {
            url.searchParams.delete('board');
        } else {
            url.searchParams.set('board', String(boardId));
        }

        history.replaceState(null, '', url);
    }

    function showEmptyBoard() {
        boardEmpty.hidden = false;
        boardContent.hidden = true;
        boardTitle.textContent = '';
        boardMeta.textContent = '';
        columnsContainer.replaceChildren();
        columnsEmpty.hidden = true;
    }

    function renderBoards() {
        boardList.replaceChildren();

        for (const board of boards) {
            const item = boardTemplate.content.firstElementChild.cloneNode(true);
            const button = item.querySelector('button');
            const count = item.querySelector('[data-count]');

            item.querySelector('[data-title]').textContent = board.title;
            count.textContent = String(board.columns_count ?? 0);
            button.dataset.boardId = String(board.id);
            boardList.append(item);
        }

        boardsEmpty.hidden = boards.length > 0;
        syncBoardSelection();
    }

    function syncBoardSelection() {
        for (const button of boardList.querySelectorAll('[data-board-id]')) {
            if (Number(button.dataset.boardId) === boardId) {
                button.setAttribute('aria-current', 'true');
            } else {
                button.removeAttribute('aria-current');
            }
        }
    }

    function renderBoard() {
        const board = currentBoard();

        if (board === null) {
            showEmptyBoard();

            return;
        }

        boardEmpty.hidden = true;
        boardContent.hidden = false;
        boardTitle.textContent = board.title;
        boardMeta.textContent = columns.length + ' ' + columnWord(columns.length);
    }

    function renderColumns() {
        columnsContainer.replaceChildren();
        columnsEmpty.hidden = columns.length > 0;

        columns.forEach((column) => {
            const item = columnTemplate.content.firstElementChild.cloneNode(true);

            item.dataset.columnId = String(column.id);
            item.querySelector('[data-title]').textContent = column.title;
            columnsContainer.append(item);
        });

        syncColumnControls();
    }

    function syncColumnControls() {
        const nodes = [...columnsContainer.children];
        const last = nodes.length - 1;

        nodes.forEach((node, index) => {
            const left = node.querySelector('[data-move="left"]');
            const right = node.querySelector('[data-move="right"]');

            left.disabled = index === 0;
            right.disabled = index === last;
        });
    }

    function reorderColumnNodes() {
        const nodes = new Map(
            [...columnsContainer.children].map((node) => [Number(node.dataset.columnId), node]),
        );
        const move = Object.hasOwn(Element.prototype, 'moveBefore')
            ? (node) => columnsContainer.moveBefore(node, null)
            : (node) => columnsContainer.append(node);

        for (const column of columns) {
            const node = nodes.get(column.id);

            if (node === undefined) {
                continue;
            }

            node.querySelector('[data-title]').textContent = column.title;
            move(node);
        }

        syncColumnControls();
    }

    async function loadBoards() {
        const data = await api('/boards');
        boards = Array.isArray(data?.boards) ? data.boards : [];

        if (boardId !== null && !boards.some((board) => board.id === boardId)) {
            boardId = null;
            updateUrl();
        }

        renderBoards();
    }

    async function loadColumns(focusColumnId = null) {
        if (boardId === null) {
            columns = [];
            showEmptyBoard();

            return;
        }

        const data = await api('/boards/' + boardId + '/columns');
        columns = Array.isArray(data?.board_columns) ? data.board_columns : [];
        renderBoard();
        renderColumns();

        if (focusColumnId !== null) {
            const button = columnsContainer.querySelector(
                '[data-column-id="' + focusColumnId + '"] [data-edit-column]',
            );

            button?.focus();
        }
    }

    async function selectBoard(id, pushUrl = true) {
        boardId = id;

        if (pushUrl) {
            updateUrl();
        }

        syncBoardSelection();

        try {
            await loadColumns();
        } catch (error) {
            if (error instanceof ApiError && error.status === 404) {
                boardId = null;
                columns = [];
                updateUrl();
                await loadBoards();
                showEmptyBoard();
                setStatus('Доска не найдена.', 'error');

                return;
            }

            setStatus(messageOf(error), 'error');
        }
    }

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
        if (boardId === null) {
            return;
        }

        const positions = {};
        columns.forEach((column, index) => {
            positions[column.id] = index;
        });

        const requestId = ++positionsRequest;

        try {
            const data = await post('/boards/' + boardId + '/columns/positions', { positions });

            if (requestId !== positionsRequest) {
                return;
            }

            if (Array.isArray(data?.board_columns)) {
                columns = data.board_columns;
                reorderColumnNodes();
            }

            setStatus('Порядок колонок сохранён.', 'ok');
        } catch (error) {
            if (requestId !== positionsRequest) {
                return;
            }

            setStatus(messageOf(error), 'error');
            await loadColumns();
        }
    }

    function moveColumn(index, delta) {
        const target = index + delta;

        if (target < 0 || target >= columns.length) {
            return;
        }

        const [column] = columns.splice(index, 1);
        columns.splice(target, 0, column);
        reorderColumnNodes();
        void savePositions();
    }

    async function deleteBoard() {
        const board = currentBoard();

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
            boardId = null;
            columns = [];
            await loadBoards();

            if (boards.length > 0) {
                await selectBoard(boards[0].id);
            } else {
                updateUrl();
                showEmptyBoard();
            }

            setStatus('Доска удалена.', 'ok');
        } catch (error) {
            setStatus(messageOf(error), 'error');
        }
    }

    async function deleteColumn(column) {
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
            await Promise.all([loadColumns(), loadBoards()]);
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
                await post('/boards/' + boardId, { title });

                boardDialog.close();
                await loadBoards();
                await loadColumns();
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
            await Promise.all([loadColumns(focusColumnId), loadBoards()]);
        } catch (error) {
            showFormError(columnError, messageOf(error), columnForm.elements.title);
            columnForm.elements.title.focus();
        } finally {
            submit.disabled = false;
        }
    });

    boardDialog.addEventListener('close', () => showFormError(boardError, '', boardForm.elements.title));
    columnDialog.addEventListener('close', () => showFormError(columnError, '', columnForm.elements.title));

    document.querySelector('[data-create-board]').addEventListener('click', () => openBoardDialog());
    document.querySelector('[data-edit-board]').addEventListener('click', () => openBoardDialog(currentBoard()));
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

        const item = button.closest('[data-column-id]');

        if (item === null) {
            return;
        }

        const id = Number(item.dataset.columnId);
        const index = columns.findIndex((column) => column.id === id);

        if (index === -1) {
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
        const requested = Number(new URLSearchParams(location.search).get('board'));

        if (Number.isInteger(requested) && requested > 0) {
            boardId = requested;
        }

        try {
            await loadBoards();

            if (boardId !== null) {
                await selectBoard(boardId, false);
                updateUrl();
            } else if (boards.length > 0) {
                await selectBoard(boards[0].id, false);
                updateUrl();
            } else {
                updateUrl();
                showEmptyBoard();
            }
        } catch (error) {
            setStatus(messageOf(error), 'error');
        }
    })();
})();
