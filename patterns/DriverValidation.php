<?php

require_once __DIR__ . '/PassengerValidation.php';

class DriverValidation extends PassengerValidation
{
    // BASIC DRIVER REGISTRATION
    public function validate(array $data): array
    {
        return parent::validate($data);
    }

    // DRIVER AND VEHICLE VERIFICATION
    public function validateVerification(array $data): array
    {
        $errors = [];

        $licenseNumber = $this->getText(
            $data, 'license_number'
        );

        $licenseExpiry = $this->getText(
            $data, 'license_expiry'
        );

        $vehicleType = $this->getText(
            $data, 'vehicle_type'
        );

        $plateNumber = strtoupper(
            $this->getText($data, 'plate_number')
        );

        $unitNumber = $this->getText(
            $data, 'unit_number'
        );

        $operatorName = $this->getText(
            $data, 'operator_name'
        );

        // LICENSE NUMBER

        if ($licenseNumber === '') {

            $errors['license_number'] =
                'Driver license number is required.';

        } elseif (strlen($licenseNumber) > 50) {

            $errors['license_number'] =
                'License number is too long.';

        }

        // LICENSE EXPIRATION

        $timezone = new DateTimeZone('Asia/Manila');

        $today = new DateTimeImmutable(
            'today',
            $timezone
        );

        $expiryDate = strpos($licenseExpiry, "\0") === false
            ? DateTimeImmutable::createFromFormat(
                '!Y-m-d',
                $licenseExpiry,
                $timezone
            )
            : false;

        if (
            !$expiryDate ||
            $expiryDate->format('Y-m-d') !== $licenseExpiry ||
            $expiryDate < $today
        ) {

            $errors['license_expiry'] =
                'Please provide a valid, unexpired license.';

        }

        // VEHICLE TYPE

        if (!in_array(
            $vehicleType,
            ['Bus', 'Van'],
            true
        )) {

            $errors['vehicle_type'] =
                'Please select Bus or Van.';

        }

        // PLATE NUMBER

        if (!preg_match(
            '/^[A-Z0-9][A-Z0-9 -]{1,29}$/D',
            $plateNumber
        )) {

            $errors['plate_number'] =
                'Please enter a valid plate number.';

        }

        // UNIT NUMBER

        if (strlen($unitNumber) > 50) {

            $errors['unit_number'] =
                'Unit number is too long.';

        }

        // TRANSPORT OPERATOR

        if (
            $operatorName === '' ||
            strlen($operatorName) > 150
        ) {

            $errors['operator_name'] =
                'Please enter a valid operator name.';

        }

        return $errors;
    }
}
