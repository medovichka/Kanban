<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Boards\BoardService;
use App\Cards\CardService;
use App\Http\Controller;
use App\Http\InteractsWithSession;
use App\Http\Request;
use App\Http\Requests\Boards\CreateBoardCardRequest;
use App\Http\Requests\Boards\CreateBoardColumnRequest;
use App\Http\Requests\Boards\CreateBoardRequest;
use App\Http\Requests\Boards\MoveBoardCardRequest;
use App\Http\Requests\Boards\UpdateBoardCardRequest;
use App\Http\Requests\Boards\UpdateBoardColumnRequest;
use App\Http\Requests\Boards\UpdateBoardRequest;
use App\Http\Response;
use App\Models\User;
use App\Mvc\Request\AbstractRequest;
use App\Mvc\Request\Parameters\IntegerParameter;
use InvalidArgumentException;

final class BoardController extends Controller
{
    use InteractsWithSession;

    public function handle(Request $request): Response
    {
        $user = $this->user();

        if ($user === null) {
            return $this->json(['error' => 'unauthorized'], 401);
        }

        $boardId = $this->idParameter('boardId', 'доски');

        if ($boardId instanceof Response) {
            return $boardId;
        }

        $columnId = $this->idParameter('columnId', 'колонки');

        if ($columnId instanceof Response) {
            return $columnId;
        }

        $cardId = $this->idParameter('cardId', 'карточки');

        if ($cardId instanceof Response) {
            return $cardId;
        }

        return match ($this->action()) {
            'boards' => $this->boards($user),
            'createBoard' => $this->respond(new CreateBoardRequest(
                $request,
                $this->service(BoardService::class),
                $user,
            )),
            'editBoard' => $this->respond(new UpdateBoardRequest(
                $request,
                $this->service(BoardService::class),
                $user,
                (int) $boardId,
            )),
            'deleteBoard' => $this->deleteBoard($user, (int) $boardId),
            'boardColumns' => $this->boardColumns($user, (int) $boardId),
            'createBoardColumn' => $this->respond(new CreateBoardColumnRequest(
                $request,
                $this->service(BoardService::class),
                $user,
                (int) $boardId,
            )),
            'editBoardColumn' => $this->respond(new UpdateBoardColumnRequest(
                $request,
                $this->service(BoardService::class),
                $user,
                (int) $boardId,
                (int) $columnId,
            )),
            'deleteBoardColumn' => $this->deleteBoardColumn($user, (int) $boardId, (int) $columnId),
            'newOrdinalPositions' => $this->newOrdinalPositions($request, $user, (int) $boardId),
            'cards' => $this->cards($user, (int) $boardId, (int) $columnId),
            'createCard' => $this->respond(new CreateBoardCardRequest(
                $request,
                $this->service(CardService::class),
                $user,
                (int) $boardId,
                (int) $columnId,
            )),
            'editCard' => $this->respond(new UpdateBoardCardRequest(
                $request,
                $this->service(CardService::class),
                $user,
                (int) $cardId,
            )),
            'deleteCard' => $this->deleteCard($user, (int) $cardId),
            'moveCard' => $this->moveCard($request, $user, (int) $cardId),
            default => $this->json(['error' => 'not_found'], 404),
        };
    }

    private function boards(User $user): Response
    {
        $boards = array_map(
            static fn ($board): array => $board->toApi(),
            $this->service(BoardService::class)->boardsFor($user),
        );

        return $this->json(['boards' => $boards]);
    }

    private function deleteBoard(User $user, int $boardId): Response
    {
        $deleted = $this->service(BoardService::class)->deleteBoard($user, $boardId);

        if (!$deleted) {
            return $this->json(['error' => 'board_not_found'], 404);
        }

        return $this->json(['deleted' => true]);
    }

    private function boardColumns(User $user, int $boardId): Response
    {
        $columns = $this->service(BoardService::class)->columnsFor($user, $boardId);

        if ($columns === null) {
            return $this->json(['error' => 'board_not_found'], 404);
        }

        return $this->json(['board_columns' => $this->columnsToApi($columns)]);
    }

    private function deleteBoardColumn(User $user, int $boardId, int $columnId): Response
    {
        $deleted = $this->service(BoardService::class)->deleteColumn($user, $boardId, $columnId);

        if (!$deleted) {
            return $this->json(['error' => 'board_column_not_found'], 404);
        }

        return $this->json(['deleted' => true]);
    }

    private function newOrdinalPositions(Request $request, User $user, int $boardId): Response
    {
        $positions = $request->raw('positions');

        if (!is_array($positions)) {
            return $this->json([
                'error' => 'validation_failed',
                'errors' => ['Поле «positions» должно быть объектом вида column_id => ordinal_position.'],
            ], 422);
        }

        try {
            $columns = $this->service(BoardService::class)->reorderColumns($user, $boardId, $positions);
        } catch (InvalidArgumentException $e) {
            return $this->json([
                'error' => 'validation_failed',
                'errors' => [$e->getMessage()],
            ], 422);
        }

        if ($columns === null) {
            return $this->json(['error' => 'board_not_found'], 404);
        }

        return $this->json(['board_columns' => $this->columnsToApi($columns)]);
    }

    private function cards(User $user, int $boardId, int $columnId): Response
    {
        $cards = $this->service(CardService::class)->cardsForColumn($user, $boardId, $columnId);

        if ($cards === null) {
            return $this->json(['error' => 'board_column_not_found'], 404);
        }

        return $this->json(['cards' => $this->cardsToApi($cards)]);
    }

    private function deleteCard(User $user, int $cardId): Response
    {
        $deleted = $this->service(CardService::class)->deleteCard($user, $cardId);

        if (!$deleted) {
            return $this->json(['error' => 'card_not_found'], 404);
        }

        return $this->json(['deleted' => true]);
    }

    private function moveCard(Request $request, User $user, int $cardId): Response
    {
        $column = (new IntegerParameter('column_id', 'Колонка'))->normalize($request->raw('column_id'));
        $position = (new IntegerParameter('position', 'Позиция'))->normalize($request->raw('position'));

        $errors = [];

        foreach (['column_id' => $column, 'position' => $position] as $name => $value) {
            if ($value === null || $value === false) {
                $errors[] = sprintf('Поле «%s» обязательно и должно быть целым числом.', $name);
            }
        }

        if ($errors !== []) {
            return $this->json(['error' => 'validation_failed', 'errors' => $errors], 422);
        }

        return $this->respond(new MoveBoardCardRequest(
            $request,
            $this->service(CardService::class),
            $user,
            $cardId,
        ));
    }

    private function respond(AbstractRequest $request): Response
    {
        if (!$request->isValid()) {
            return $this->json([
                'error' => 'validation_failed',
                'errors' => $request->errors(),
            ], 422);
        }

        return $request->execute()->toResponse();
    }

    private function idParameter(string $name, string $entity): int|Response|null
    {
        $value = $this->parameter($name);

        if ($value === null) {
            return null;
        }

        $id = (new IntegerParameter($name, $entity))->normalize($value);

        if ($id === null || $id === false || $id <= 0) {
            return $this->json([
                'error' => 'validation_failed',
                'errors' => [sprintf('Идентификатор %s должен быть положительным целым числом.', $entity)],
            ], 422);
        }

        return $id;
    }

    private function columnsToApi(array $columns): array
    {
        return array_map(
            static fn ($column): array => $column->toApi(),
            $columns,
        );
    }

    private function cardsToApi(array $cards): array
    {
        return array_map(
            static fn ($card): array => $card->toApi(),
            $cards,
        );
    }
}
