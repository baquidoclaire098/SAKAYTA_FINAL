<?php

require_once __DIR__ . '/RegistrationValidationStrategy.php';

final class RegistrationValidator
{
    private RegistrationValidationStrategy $strategy;

    public function __construct(
        RegistrationValidationStrategy $strategy
    ) {
        $this->strategy = $strategy;
    }

    public function setStrategy(
        RegistrationValidationStrategy $strategy
    ): void {

        $this->strategy = $strategy;
    }

    public function validate(array $data): array
    {
        return $this->strategy->validate($data);
    }
}
