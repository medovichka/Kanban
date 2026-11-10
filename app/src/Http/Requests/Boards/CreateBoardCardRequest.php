<?php

declare(strict_types=1);

namespace App\Http\Requests\Boards;

use App\Cards\CardService;
use App\Http\Request;
use App\Models\User;
use App\Mvc\Request\AbstractRequest;
use App\Mvc\Request\Parameters\StringParameter;
use App\Mvc\Request\Parameters\TextParameter;
use App\Mvc\Response\JsonResponse;
use App\Mvc\Response\ResponseModel;

final class CreateBoardCardRequest extends AbstractRequest
{
    public function __construct(
        Request $request,
        private readonly CardService $cards,
        private readonly User $user,
        private readonly int $boardId,
        private readonly int $columnId,
    ) {
        parent::__construct($request);
    }

    protected function parameters(): array
    {
        return [
            new StringParameter('title', 'Название карточки', 1, 200),
            new TextParameter('description', 'Описание', 5000, false),
        ];
    }

    public function execute(): ResponseModel
    {
        $description = $this->value('description');
        $card = $this->cards->createCard(
            $this->user,
            $this->boardId,
            $this->columnId,
            (string) $this->value('title'),
            is_string($description) && $description !== '' ? $description : null,
        );

        if ($card === null) {
            return new JsonResponse(['error' => 'board_column_not_found'], 404);
        }

        return new JsonResponse(['card' => $card->toApi()], 201);
    }
}
