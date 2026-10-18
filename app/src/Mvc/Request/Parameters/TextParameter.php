<?php

declare(strict_types=1);

namespace App\Mvc\Request\Parameters;

final class TextParameter extends StringParameter
{
    public function __construct(
        string $name,
        string $label,
        int $max = 5000,
        bool $required = false,
    ) {
        parent::__construct($name, $label, 0, $max, true, $required);
    }
}
