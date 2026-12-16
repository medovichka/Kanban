/*
 * Проверки редьюсера стора: node tests/js/store.test.mjs (из app/).
 * Сборка и браузер не нужны: store.js — чистый JS без DOM.
 */
import assert from 'node:assert/strict';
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
} from '../../public/assets/store.js';

const boards = [
    { id: 1, title: 'A', columns_count: 2 },
    { id: 2, title: 'B', columns_count: 0 },
];

// Доска из адресной строки остаётся выбранной, если она есть в списке...
let store = createStore(reducer, { ...initialState, boardId: 2 });
store.dispatch({ type: 'boards/loaded', boards });
assert.equal(store.getState().boardId, 2);

// ...и сбрасывается, если её больше нет.
store = createStore(reducer, { ...initialState, boardId: 99 });
store.dispatch({ type: 'boards/loaded', boards });
assert.equal(store.getState().boardId, null);

// Счётчик колонок: до загрузки — columns_count, после — длина кэша колонок.
store = createStore(reducer, { ...initialState, boardId: 1 });
store.dispatch({ type: 'boards/loaded', boards });
assert.equal(columnCount(store.getState(), boards[0]), 2);
assert.equal(selectedColumnsKnown(store.getState()), false);

store.dispatch({ type: 'columns/loaded', boardId: 1, columns: [{ id: 10 }, { id: 11 }, { id: 12 }] });
assert.equal(selectedColumnsKnown(store.getState()), true);
assert.equal(columnCount(store.getState(), boards[0]), 3, 'кэш важнее старого columns_count');
assert.equal(columnCount(store.getState(), boards[1]), 0);

// Перестановка колонок; выход за границы — no-op.
store.dispatch({ type: 'columns/moved', boardId: 1, from: 0, to: 2 });
assert.deepEqual(selectedColumns(store.getState()).map((c) => c.id), [11, 12, 10]);
store.dispatch({ type: 'columns/moved', boardId: 1, from: 0, to: -1 });
assert.deepEqual(selectedColumns(store.getState()).map((c) => c.id), [11, 12, 10]);

// Кэш колонок переживает переключение доски.
store.dispatch({ type: 'board/selected', boardId: 2 });
assert.equal(selectedColumnsKnown(store.getState()), false);
store.dispatch({ type: 'columns/loaded', boardId: 2, columns: [{ id: 20 }] });
store.dispatch({ type: 'board/selected', boardId: 1 });
assert.deepEqual(selectedColumns(store.getState()).map((c) => c.id), [11, 12, 10]);
assert.equal(selectedBoard(store.getState()).id, 1);

// Удаление выбранной доски из списка снимает выбор.
store.dispatch({ type: 'boards/loaded', boards: [boards[1]] });
assert.equal(store.getState().boardId, null);

// Один вызов подписчика на изменение, ноль — на повтор и после отписки.
let calls = 0;
const unsubscribe = store.subscribe(() => calls++);
store.dispatch({ type: 'board/selected', boardId: 2 });
store.dispatch({ type: 'board/selected', boardId: 2 });
assert.equal(calls, 1);
unsubscribe();
store.dispatch({ type: 'board/selected', boardId: null });
assert.equal(calls, 1);

// Статус: пустое сообщение очищает строку.
store.dispatch({ type: 'status/set', message: 'Готово', kind: 'ok' });
assert.deepEqual(store.getState().status, { message: 'Готово', kind: 'ok' });
store.dispatch({ type: 'status/set', message: '' });
assert.equal(store.getState().status, null);

// Неизвестное действие не меняет состояние.
const before = store.getState();
store.dispatch({ type: 'nope' });
assert.equal(store.getState(), before);

// Карточки: кэш по колонке, удаление и «ещё не загружали».
assert.equal(columnCardsKnown(store.getState(), 11), false);
assert.deepEqual(columnCards(store.getState(), 11), []);

store.dispatch({ type: 'cards/loaded', columnId: 11, cards: [{ id: 1, title: 'A' }, { id: 2, title: 'B' }] });
assert.equal(columnCardsKnown(store.getState(), 11), true);
assert.deepEqual(columnCards(store.getState(), 11).map((c) => c.id), [1, 2]);

store.dispatch({ type: 'cards/removed', columnId: 11, cardId: 1 });
assert.deepEqual(columnCards(store.getState(), 11).map((c) => c.id), [2]);

// Удаление из незагруженной колонки — no-op.
const beforeCard = store.getState();
store.dispatch({ type: 'cards/removed', columnId: 99, cardId: 1 });
assert.equal(store.getState(), beforeCard);

console.log('store: все проверки прошли');
