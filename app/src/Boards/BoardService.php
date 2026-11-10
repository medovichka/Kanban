<?php

declare(strict_types=1);

namespace App\Boards;

use App\Database\Connection;
use App\Models\Board;
use App\Models\BoardColumn;
use App\Models\User;
use InvalidArgumentException;

final class BoardService
{
    public function boardsFor(User $user): array
    {
        return Board::query()
            ->where('user_id', $user->getKey())
            ->withCount('columns')
            ->orderBy('id')
            ->get()
            ->all();
    }

    public function createBoard(User $user, string $title): Board
    {
        return Board::query()->create([
            'group_id' => null,
            'user_id' => (int) $user->getKey(),
            'title' => $title,
        ]);
    }

    public function findBoard(User $user, int $boardId): ?Board
    {
        return Board::query()
            ->where('user_id', $user->getKey())
            ->find($boardId);
    }

    public function updateBoard(User $user, int $boardId, string $title): ?Board
    {
        $board = $this->findBoard($user, $boardId);

        if ($board === null) {
            return null;
        }

        $board->title = $title;
        $board->save();

        return $board;
    }

    public function deleteBoard(User $user, int $boardId): bool
    {
        $board = $this->findBoard($user, $boardId);

        if ($board === null) {
            return false;
        }

        $board->delete();

        return true;
    }

    public function columnsFor(User $user, int $boardId): ?array
    {
        $board = $this->findBoard($user, $boardId);

        if ($board === null) {
            return null;
        }

        return $this->columns($board);
    }

    public function createColumn(User $user, int $boardId, string $title): ?BoardColumn
    {
        $board = $this->findBoard($user, $boardId);

        if ($board === null) {
            return null;
        }

        $max = BoardColumn::query()->where('board_id', $board->getKey())->max('position');

        return BoardColumn::query()->create([
            'board_id' => (int) $board->getKey(),
            'title' => $title,
            'position' => $max === null ? 0 : ((int) $max) + 1,
        ]);
    }

    public function updateColumn(User $user, int $boardId, int $columnId, string $title): ?BoardColumn
    {
        $board = $this->findBoard($user, $boardId);

        if ($board === null) {
            return null;
        }

        $column = BoardColumn::query()
            ->where('board_id', $board->getKey())
            ->find($columnId);

        if ($column === null) {
            return null;
        }

        $column->title = $title;
        $column->save();

        return $column;
    }

    public function deleteColumn(User $user, int $boardId, int $columnId): bool
    {
        $board = $this->findBoard($user, $boardId);

        if ($board === null) {
            return false;
        }

        $column = BoardColumn::query()
            ->where('board_id', $board->getKey())
            ->find($columnId);

        if ($column === null) {
            return false;
        }

        $column->delete();

        return true;
    }

    public function reorderColumns(User $user, int $boardId, array $positions): ?array
    {
        $board = $this->findBoard($user, $boardId);

        if ($board === null) {
            return null;
        }

        $columns = BoardColumn::query()->where('board_id', $board->getKey())->get();

        if (count($positions) !== $columns->count()) {
            throw new InvalidArgumentException('Нужно передать позиции всех колонок доски.');
        }

        $byId = $columns->keyBy('id');
        $values = [];

        foreach ($positions as $columnId => $position) {
            $id = filter_var($columnId, FILTER_VALIDATE_INT);
            $ordinal = filter_var($position, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);

            if ($id === false || !$byId->has($id)) {
                throw new InvalidArgumentException('Колонка не принадлежит доске.');
            }

            if ($ordinal === false) {
                throw new InvalidArgumentException('Позиция колонки должна быть целым неотрицательным числом.');
            }

            $values[$id] = $ordinal;
        }

        if (count(array_unique($values)) !== count($values)) {
            throw new InvalidArgumentException('Позиции колонок не должны пересекаться.');
        }

        Connection::capsule()->getConnection()->transaction(static function () use ($values, $byId): void {
            foreach ($values as $id => $position) {
                $column = $byId->get($id);

                if ($column === null) {
                    continue;
                }

                $column->position = $position;
                $column->save();
            }
        });

        return $this->columns($board);
    }

    private function columns(Board $board): array
    {
        return BoardColumn::query()
            ->where('board_id', $board->getKey())
            ->orderBy('position')
            ->orderBy('id')
            ->get()
            ->all();
    }
}
