<?php

declare(strict_types=1);

namespace App\Mvc\Request\Parameters;

use App\Mvc\Request\Parameter;

final class IntegerParameter extends Parameter
{
    public function __construct(
        string $name,
        string $label,
        private readonly int $min = 0,
        private readonly ?int $max = null,
    ) {
        parent::__construct($name, $label);
    }

    public function normalize(mixed $value): mixed
    {
        if (is_int($value)) {
            return $value;
        }

        return is_string($value) && trim($value) !== ''
            ? filter_var(trim($value), FILTER_VALIDATE_INT)
            : null;
    }

    public function validate(mixed $value): ?string
    {
        if ($value === null || $value === false) {
            return null;
        }

        if ($value < $this->min) {
            return sprintf('Поле «%s» должно быть не меньше %d.', $this->label, $this->min);
        }

        if ($this->max !== null && $value > $this->max) {
            return sprintf('Поле «%s» должно быть не больше %d.', $this->label, $this->max);
        }

        return null;
    }
}
