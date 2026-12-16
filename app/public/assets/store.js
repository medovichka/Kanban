/*
 * Стор страницы досок: единственный источник данных и один рендер на dispatch.
 * Форма API как у Redux (createStore/getState/dispatch/subscribe), но без
 * зависимостей: файл чистый, DOM не трогает, поэтому его можно проверить в node.
 */

export function createStore(reducer, preloadedState) {
    let state = preloadedState;
    const listeners = new Set();

    return {
        getState: () => state,

        dispatch(action) {
            const next = reducer(state, action);

            if (next !== state) {
                state = next;

                for (const listener of listeners) {
                    listener(state);
                }
            }

            return action;
        },

        subscribe(listener) {
            listeners.add(listener);

            return () => listeners.delete(listener);
        },
    };
}

export const initialState = {
    boards: [],      // список досок с сервера: id, title, columns_count
    boardId: null,   // выбранная доска
    columns: {},     // колонки по id доски — единственная правда о колонках
    cards: {},       // карточки по id колонки — единственная правда о карточках
    status: null,    // { message, kind } для строки состояния
};

export function reducer(state, action) {
    switch (action.type) {
        case 'boards/loaded': {
            const boardId = action.boards.some((board) => board.id === state.boardId)
                ? state.boardId
                : null;

            return { ...state, boards: action.boards, boardId };
        }

        case 'board/selected':
            return state.boardId === action.boardId ? state : { ...state, boardId: action.boardId };

        case 'columns/loaded':
            return {
                ...state,
                columns: { ...state.columns, [action.boardId]: action.columns },
            };

        case 'cards/loaded':
            return {
                ...state,
                cards: { ...state.cards, [action.columnId]: action.cards },
            };

        case 'cards/removed': {
            if (!Array.isArray(state.cards[action.columnId])) {
                return state;
            }

            return {
                ...state,
                cards: {
                    ...state.cards,
                    [action.columnId]: state.cards[action.columnId].filter((card) => card.id !== action.cardId),
                },
            };
        }

        case 'columns/moved': {
            const list = state.columns[action.boardId];

            if (list === undefined || action.from === action.to) {
                return state;
            }

            if (action.from < 0 || action.from >= list.length || action.to < 0 || action.to >= list.length) {
                return state;
            }

            const next = [...list];
            next.splice(action.to, 0, ...next.splice(action.from, 1));

            return { ...state, columns: { ...state.columns, [action.boardId]: next } };
        }

        case 'status/set':
            return {
                ...state,
                status: action.message === '' ? null : { message: action.message, kind: action.kind || '' },
            };

        default:
            return state;
    }
}

/* ——— Селекторы: считают из состояния, а не хранят свою копию ——— */

export const selectedBoard = (state) => state.boards.find((board) => board.id === state.boardId) ?? null;

export const selectedColumns = (state) => state.columns[state.boardId] ?? [];

// undefined в кэше значит «ещё не загружали», а не «колонок нет».
export const selectedColumnsKnown = (state) => state.columns[state.boardId] !== undefined;

// Загруженные колонки важнее columns_count из /boards: после создания или
// удаления колонки счётчик пересчитывается, а второй запрос списка не нужен.
export const columnCount = (state, board) => state.columns[board.id]?.length ?? board.columns_count ?? 0;

// Карточки колонки: undefined значит «ещё не загружали».
export const columnCards = (state, columnId) => state.cards[columnId] ?? [];

export const columnCardsKnown = (state, columnId) => state.cards[columnId] !== undefined;
