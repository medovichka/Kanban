<?php

declare(strict_types=1);

namespace App\Cards;

use App\Boards\BoardService;
use App\Database\Connection;
use App\Models\Board;
use App\Models\BoardColumn;
use App\Models\Card;
use App\Models\User;
use InvalidArgumentException;

final class CardService
{
    public function __construct(private readonly BoardService $boards)
    {
    }

    public function cardsForColumn(User $user, int $boardId, int $columnId): ?array
    {
        $column = $this->column($user, $boardId, $columnId);

        if ($column === null) {
            return null;
        }

        return $this->cards($column);
    }

    public function findCard(User $user, int $cardId): ?Card
    {
        $card = Card::query()->find($cardId);

        if (!$card instanceof Card || !$this->ownsColumn($user, (int) $card->column_id)) {
            return null;
        }

        return $card;
    }

    public function createCard(
        User $user,
        int $boardId,
        int $columnId,
        string $title,
        ?string $description = null,
    ): ?Card {
        $column = $this->column($user, $boardId, $columnId);

        if ($column === null) {
            return null;
        }

        $max = Card::query()->where('column_id', $column->getKey())->max('position');

        return Card::query()->create([
            'column_id' => (int) $column->getKey(),
            'user_id' => (int) $user->getKey(),
            'title' => $title,
            'description' => $description,
            'position' => $max === null ? 0 : ((int) $max) + 1,
        ]);
    }

    public function updateCard(User $user, int $cardId, string $title, ?string $description = null): ?Card
    {
        $card = $this->findCard($user, $cardId);

        if ($card === null) {
            return null;
        }

        $card->title = $title;
        $card->description = $description;
        $card->save();

        return $card;
    }

    public function deleteCard(User $user, int $cardId): bool
    {
        $card = $this->findCard($user, $cardId);

        if ($card === null) {
            return false;
        }

        $card->delete();

        return true;
    }

    /**
     * Перенос карточки в другую колонку и/или на новую позицию.
     * Позиции в целевой колонке пересчитываются без «дыр», исходная колонка
     * тоже уплотняется. В ответе — карточка и полный список целевой колонки,
     * чтобы клиенту не нужен второй запрос.
     */
    public function moveCard(User $user, int $cardId, int $columnId, int $position): ?array
    {
        $card = $this->findCard($user, $cardId);

        if ($card === null) {
            return null;
        }

        $sourceId = (int) $card->column_id;
        $board = $this->boardOfColumn($user, $sourceId);

        if ($board === null) {
            return null;
        }

        $target = $this->column($user, (int) $board->getKey(), $columnId);

        if ($target === null) {
            return null;
        }

        Connection::capsule()->getConnection()->transaction(static function () use ($card, $columnId, $position, $sourceId): void {
            $others = Card::query()
                ->where('column_id', $columnId)
                ->where('id', '!=', $card->getKey())
                ->orderBy('position')
                ->orderBy('id')
                ->get()
                ->all();

            $limit = max(0, min($position, count($others)));
            $sequence = [
                ...array_slice($others, 0, $limit),
                $card,
                ...array_slice($others, $limit),
            ];

            foreach ($sequence as $index => $item) {
                $item->column_id = $columnId;
                $item->position = $index;
                $item->save();
            }

            if ($sourceId === $columnId) {
                return;
            }

            $rest = Card::query()
                ->where('column_id', $sourceId)
                ->orderBy('position')
                ->orderBy('id')
                ->get()
                ->all();

            foreach ($rest as $index => $item) {
                if ((int) $item->position === $index) {
                    continue;
                }

                $item->position = $index;
                $item->save();
            }
        });

        return [
            'card' => $card->refresh(),
            'cards' => $this->cards($target),
        ];
    }

    private function column(User $user, int $boardId, int $columnId): ?BoardColumn
    {
        $board = $this->boards->findBoard($user, $boardId);

        if ($board === null) {
            return null;
        }

        $column = BoardColumn::query()
            ->where('board_id', $board->getKey())
            ->find($columnId);

        return $column instanceof BoardColumn ? $column : null;
    }

    private function boardOfColumn(User $user, int $columnId): ?Board
    {
        $column = BoardColumn::query()->find($columnId);

        if (!$column instanceof BoardColumn) {
            return null;
        }

        $board = Board::query()->find($column->board_id);

        if (!$board instanceof Board || (int) $board->user_id !== (int) $user->getKey()) {
            return null;
        }

        return $board;
    }

    private function ownsColumn(User $user, int $columnId): bool
    {
        return $this->boardOfColumn($user, $columnId) !== null;
    }

    private function cards(BoardColumn $column): array
    {
        return Card::query()
            ->where('column_id', $column->getKey())
            ->orderBy('position')
            ->orderBy('id')
            ->get()
            ->all();
    }
}
