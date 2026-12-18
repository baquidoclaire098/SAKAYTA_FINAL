<?php

require_once __DIR__ . '/RegistrationValidationStrategy.php';

class PassengerValidation implements RegistrationValidationStrategy
{
    public function validate(array $data): array
    {
        $errors = [];

        $fullName = $this->getText($data, 'full_name');
        $email = $this->getText($data, 'email');
        $phone = $this->getText($data, 'phone_number');

        $password = is_string($data['password'] ?? null)
            ? $data['password']
            : '';

        $confirmPassword = is_string(
            $data['confirm_password'] ?? null
        )
            ? $data['confirm_password']
            : '';

        // FULL NAME VALIDATION

        if ($fullName === '') {

            $errors['full_name'] =
                'Full name is required.';

        } elseif (strlen($fullName) > 150) {

            $errors['full_name'] =
                'Full name must not exceed 150 bytes.';

        }

        // EMAIL VALIDATION

        if (
            strlen($email) > 150 ||
            !filter_var($email, FILTER_VALIDATE_EMAIL)
        ) {

            $errors['email'] =
                'Please enter a valid email address.';

        }

        // PHONE NUMBER VALIDATION

        if (!preg_match('/^09[0-9]{9}$/D', $phone)) {

            $errors['phone_number'] =
                'Please enter a valid 11-digit phone number.';

        }

        // PASSWORD VALIDATION

        if (
            strlen($password) < 8 ||
            strlen($password) > 72 ||
            strpos($password, "\0") !== false
        ) {

            $errors['password'] =
                'Password must contain 8 to 72 bytes and no null characters.';

        }

        // CONFIRM PASSWORD VALIDATION

        if (
            $confirmPassword === '' ||
            $password !== $confirmPassword
        ) {

            $errors['confirm_password'] =
                'Passwords do not match.';

        }

        return $errors;
    }

    protected function getText(
        array $data,
        string $key
    ): string {

        return is_string($data[$key] ?? null)
            ? trim($data[$key])
            : '';
    }
}
