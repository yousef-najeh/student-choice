<?php

namespace App\Core;

/**
 * Failed validation: a 422 with {"message": first error, "errors": {field: [messages]}}.
 */
final class ValidationException extends HttpException
{
    /** @param array<string, string[]> $errors */
    public function __construct(public readonly array $errors)
    {
        $first = reset($errors)[0] ?? 'The given data was invalid.';
        $more = count($errors, COUNT_RECURSIVE) - count($errors) - 1;

        if ($more > 0) {
            $first .= " (and $more more " . ($more === 1 ? 'error' : 'errors') . ')';
        }

        parent::__construct(422, $first, ['errors' => $errors]);
    }
}
