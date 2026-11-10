<?php

declare(strict_types=1);

namespace App\Http\Requests\Boards;

use App\Cards\CardService;
use App\Http\Request;
use App\Models\User;
use App\Mvc\Request\AbstractRequest;
use App\Mvc\Response\JsonResponse;
use App\Mvc\Response\ResponseModel;

/**
 * Перенос карточки. И колонка, и позиция уже проверены параметрами
 * в контроллере, поэтому здесь остаётся только сама операция.
 */
final class MoveBoardCardRequest extends AbstractRequest
{
    public function __construct(
        Request $request,
        private readonly CardService $cards,
        private readonly User $user,
        private readonly int $cardId,
    ) {
        parent::__construct($request);
    }

    protected function parameters(): array
    {
        return [];
    }

    public function execute(): ResponseModel
    {
        $moved = $this->cards->moveCard(
            $this->user,
            $this->cardId,
            (int) $this->request->raw('column_id'),
            (int) $this->request->raw('position'),
        );

        if ($moved === null) {
            return new JsonResponse(['error' => 'card_not_found'], 404);
        }

        return new JsonResponse([
            'card' => $moved['card']->toApi(),
            'cards' => array_map(static fn ($card): array => $card->toApi(), $moved['cards']),
        ]);
    }
}
