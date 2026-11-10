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

final class CreateBoardRequest extends AbstractRequest
{
    public function __construct(
        Request $request,
        private readonly BoardService $boards,
        private readonly User $user,
    ) {
        parent::__construct($request);
    }

    protected function parameters(): array
    {
        return [
            new StringParameter('title', 'Название доски', 1, 150),
        ];
    }

    public function execute(): ResponseModel
    {
        $board = $this->boards->createBoard($this->user, (string) $this->value('title'));

        return new JsonResponse(['board' => $board->toApi()], 201);
    }
}
