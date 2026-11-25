<?php

declare(strict_types=1);

namespace App\Tests\Integration\Cards;

use App\Boards\BoardService;
use App\Cards\CardService;
use App\Models\Board;
use App\Models\BoardColumn;
use App\Models\Card;
use App\Models\User;
use App\Tests\DatabaseTestCase;

final class CardServiceTest extends DatabaseTestCase
{
    private User $owner;

    private User $stranger;

    private Board $board;

    private BoardColumn $todo;

    private BoardColumn $done;

    private CardService $cards;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = $this->user('owner');
        $this->stranger = $this->user('stranger');

        $this->board = Board::query()->create([
            'user_id' => $this->owner->getKey(),
            'title' => 'Спринт',
        ]);

        $this->todo = BoardColumn::query()->create([
            'board_id' => $this->board->getKey(),
            'title' => 'To do',
            'position' => 0,
        ]);

        $this->done = BoardColumn::query()->create([
            'board_id' => $this->board->getKey(),
            'title' => 'Done',
            'position' => 1,
        ]);

        $this->cards = new CardService(new BoardService());
    }

    public function test_created_card_goes_to_column_end(): void
    {
        $first = $this->cards->createCard($this->owner, (int) $this->board->id, (int) $this->todo->id, 'Первая', null);
        $second = $this->cards->createCard($this->owner, (int) $this->board->id, (int) $this->todo->id, 'Вторая', 'описание');

        self::assertInstanceOf(Card::class, $first);
        self::assertSame(0, $first->position);
        self::assertSame(1, $second->position);
        self::assertSame((int) $this->owner->id, $second->user_id);
        self::assertSame('описание', $second->description);
    }

    public function test_stranger_cannot_read_or_change_cards(): void
    {
        $card = $this->cards->createCard($this->owner, (int) $this->board->id, (int) $this->todo->id, 'Секрет', null);
        self::assertNotNull($card);

        self::assertNull($this->cards->cardsForColumn($this->stranger, (int) $this->board->id, (int) $this->todo->id));
        self::assertNull($this->cards->createCard($this->stranger, (int) $this->board->id, (int) $this->todo->id, 'Чужая', null));
        self::assertNull($this->cards->findCard($this->stranger, (int) $card->id));
        self::assertFalse($this->cards->deleteCard($this->stranger, (int) $card->id));
    }

    public function test_move_card_between_columns_keeps_positions_dense(): void
    {
        $a = $this->cards->createCard($this->owner, (int) $this->board->id, (int) $this->todo->id, 'A', null);
        $b = $this->cards->createCard($this->owner, (int) $this->board->id, (int) $this->todo->id, 'B', null);
        $c = $this->cards->createCard($this->owner, (int) $this->board->id, (int) $this->done->id, 'C', null);
        self::assertNotNull($a);
        self::assertNotNull($b);
        self::assertNotNull($c);

        $moved = $this->cards->moveCard($this->owner, (int) $a->id, (int) $this->done->id, 0);

        self::assertIsArray($moved);
        self::assertSame([(int) $a->id, (int) $c->id], array_map(static fn (Card $card): int => (int) $card->id, $moved['cards']));
        self::assertSame([0, 1], array_map(static fn (Card $card): int => $card->position, $moved['cards']));

        $todoCards = $this->cards->cardsForColumn($this->owner, (int) $this->board->id, (int) $this->todo->id);

        self::assertCount(1, $todoCards);
        self::assertSame(0, $todoCards[0]->position, 'в исходной колонке позиции тоже не должны оставаться с дырой');
    }

    public function test_move_within_column_respects_position(): void
    {
        $a = $this->cards->createCard($this->owner, (int) $this->board->id, (int) $this->todo->id, 'A', null);
        $b = $this->cards->createCard($this->owner, (int) $this->board->id, (int) $this->todo->id, 'B', null);
        $c = $this->cards->createCard($this->owner, (int) $this->board->id, (int) $this->todo->id, 'C', null);

        $moved = $this->cards->moveCard($this->owner, (int) $c->id, (int) $this->todo->id, 0);

        self::assertIsArray($moved);
        self::assertSame(
            [(int) $c->id, (int) $a->id, (int) $b->id],
            array_map(static fn (Card $card): int => (int) $card->id, $moved['cards']),
        );
    }

    public function test_move_to_foreign_column_is_rejected(): void
    {
        $card = $this->cards->createCard($this->owner, (int) $this->board->id, (int) $this->todo->id, 'A', null);
        $foreignBoard = Board::query()->create(['user_id' => $this->stranger->getKey(), 'title' => 'Чужая']);
        $foreignColumn = BoardColumn::query()->create([
            'board_id' => $foreignBoard->getKey(),
            'title' => 'Чужая колонка',
            'position' => 0,
        ]);

        self::assertNull($this->cards->moveCard($this->owner, (int) $card->id, (int) $foreignColumn->id, 0));
    }

    public function test_deleted_card_disappears_from_column(): void
    {
        $card = $this->cards->createCard($this->owner, (int) $this->board->id, (int) $this->todo->id, 'A', null);

        self::assertTrue($this->cards->deleteCard($this->owner, (int) $card->id));
        self::assertSame([], $this->cards->cardsForColumn($this->owner, (int) $this->board->id, (int) $this->todo->id));
    }

    private function user(string $prefix): User
    {
        return User::query()->create([
            'name' => $prefix,
            'email' => $prefix . '-' . bin2hex(random_bytes(4)) . '@example.com',
            'password' => password_hash('secret1234', PASSWORD_DEFAULT),
        ]);
    }
}
