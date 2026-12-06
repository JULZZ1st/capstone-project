<?php

namespace App\Exceptions;

use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;

class DuplicateBankTransactionsException extends ValidationException
{
    public function __construct(
        Validator $validator,
        public readonly array $duplicates,
        public readonly int $rowsSubmitted,
    ) {
        parent::__construct($validator);
    }

    public static function make(array $duplicates, int $rowsSubmitted): self
    {
        $validator = validator([], []);
        $validator->errors()->add('statement', 'Duplicate transactions detected. No financial records were created.');

        return new self($validator, $duplicates, $rowsSubmitted);
    }
}
