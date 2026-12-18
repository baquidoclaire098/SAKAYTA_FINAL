<?php

interface RegistrationValidationStrategy
{
    public function validate(array $data): array;
}
