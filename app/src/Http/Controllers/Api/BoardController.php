<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Boards\BoardService;
use App\Http\Controller;
use App\Http\InteractsWithSession;
use App\Http\Request;
use App\Http\Requests\Boards\CreateBoardColumnRequest;
use App\Http\Requests\Boards\CreateBoardRequest;
use App\Http\Requests\Boards\UpdateBoardColumnRequest;
use App\Http\Requests\Boards\UpdateBoardRequest;
use App\Http\Response;
use App\Models\User;
use App\Mvc\Request\AbstractRequest;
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

        return match ($this->action()) {
            'boards' => $this->boards($request, $user),
            'createBoard' => $this->createBoard($request, $user),
            'editBoard' => $this->editBoard($request, $user),
            'deleteBoard' => $this->deleteBoard($request, $user),
            'boardColumns' => $this->boardColumns($request, $user),
            'createBoardColumn' => $this->createBoardColumn($request, $user),
            'editBoardColumn' => $this->editBoardColumn($request, $user),
            'deleteBoardColumn' => $this->deleteBoardColumn($request, $user),
            'newOrdinalPositions' => $this->newOrdinalPositions($request, $user),
            default => $this->json(['error' => 'not_found'], 404),
        };
    }

    private function boards(Request $request, User $user): Response
    {
        $boards = array_map(
            static fn ($board): array => $board->toApi(),
            $this->service(BoardService::class)->boardsFor($user),
        );

        return $this->json(['boards' => $boards]);
    }

    private function createBoard(Request $request, User $user): Response
    {
        return $this->respond(new CreateBoardRequest(
            $request,
            $this->service(BoardService::class),
            $user,
        ));
    }

    private function editBoard(Request $request, User $user): Response
    {
        return $this->respond(new UpdateBoardRequest(
            $request,
            $this->service(BoardService::class),
            $user,
            $this->boardId(),
        ));
    }

    private function deleteBoard(Request $request, User $user): Response
    {
        $deleted = $this->service(BoardService::class)->deleteBoard($user, $this->boardId());

        if (!$deleted) {
            return $this->json(['error' => 'board_not_found'], 404);
        }

        return $this->json(['deleted' => true]);
    }

    private function boardColumns(Request $request, User $user): Response
    {
        $columns = $this->service(BoardService::class)->columnsFor($user, $this->boardId());

        if ($columns === null) {
            return $this->json(['error' => 'board_not_found'], 404);
        }

        return $this->json(['board_columns' => $this->columnsToApi($columns)]);
    }

    private function createBoardColumn(Request $request, User $user): Response
    {
        return $this->respond(new CreateBoardColumnRequest(
            $request,
            $this->service(BoardService::class),
            $user,
            $this->boardId(),
        ));
    }

    private function editBoardColumn(Request $request, User $user): Response
    {
        return $this->respond(new UpdateBoardColumnRequest(
            $request,
            $this->service(BoardService::class),
            $user,
            $this->boardId(),
            $this->columnId(),
        ));
    }

    private function deleteBoardColumn(Request $request, User $user): Response
    {
        $deleted = $this->service(BoardService::class)->deleteColumn(
            $user,
            $this->boardId(),
            $this->columnId(),
        );

        if (!$deleted) {
            return $this->json(['error' => 'board_column_not_found'], 404);
        }

        return $this->json(['deleted' => true]);
    }

    private function newOrdinalPositions(Request $request, User $user): Response
    {
        $positions = $request->raw('positions');

        if (!is_array($positions)) {
            return $this->json([
                'error' => 'validation_failed',
                'errors' => ['Поле «positions» должно быть объектом вида column_id => ordinal_position.'],
            ], 422);
        }

        try {
            $columns = $this->service(BoardService::class)->reorderColumns(
                $user,
                $this->boardId(),
                $positions,
            );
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

    private function columnsToApi(array $columns): array
    {
        return array_map(
            static fn ($column): array => $column->toApi(),
            $columns,
        );
    }

    private function boardId(): int
    {
        return (int) $this->parameter('boardId', '0');
    }

    private function columnId(): int
    {
        return (int) $this->parameter('columnId', '0');
    }
}
