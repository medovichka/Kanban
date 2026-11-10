<?php

declare(strict_types=1);

namespace App\Http\Requests\Boards;

use App\Boards\BoardService;
use App\Http\Request;
use App\Models\User;
use App\Mvc\Request\AbstractRequest;
use App\Mvc\Request\Parameters\StringParameter;
use App\Mvc\Response\JsonResponse;
use App\Mvc\Response\ResponseModel;

final class CreateBoardColumnRequest extends AbstractRequest
{
    public function __construct(
        Request $request,
        private readonly BoardService $boards,
        private readonly User $user,
        private readonly int $boardId,
    ) {
        parent::__construct($request);
    }

    protected function parameters(): array
    {
        return [
            new StringParameter('title', 'Название колонки', 1, 100),
        ];
    }

    public function execute(): ResponseModel
    {
        $column = $this->boards->createColumn(
            $this->user,
            $this->boardId,
            (string) $this->value('title'),
        );

        if ($column === null) {
            return new JsonResponse(['error' => 'board_not_found'], 404);
        }

        return new JsonResponse(['board_column' => $column->toApi()], 201);
    }
}
