<?php

namespace App\Exceptions;

use RuntimeException;

class ChangeException extends RuntimeException
{
    /**
     * @param  array<int, array{table: string, id: int}>  $conflicts
     */
    public function __construct(string $message, public int $status, public array $conflicts = [])
    {
        parent::__construct($message);
    }

    public static function nothingToUndo(): self
    {
        return new self('There is nothing to undo.', 404);
    }

    public static function nothingToRedo(): self
    {
        return new self('There is nothing to redo.', 404);
    }

    /**
     * @param  array<int, array{table: string, id: int}>  $conflicts
     */
    public static function changedSince(string $verb, array $conflicts): self
    {
        return new self("Cannot {$verb}: some of the affected items were changed after this edit.", 409, $conflicts);
    }
}
