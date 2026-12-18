<?php

require_once __DIR__ . '/../includes/functions.php';

final class SystemFacade
{
    // SEND NOTIFICATION

    public function notify(
        int $userId,
        string $title,
        string $message,
        string $type = 'system'
    ): void {

        create_notification(
            $userId,
            $title,
            $message,
            $type
        );
    }

    // RECORD SYSTEM ACTIVITY

    public function recordActivity(
        int $userId,
        string $action,
        string $description
    ): void {

        log_activity(
            $userId,
            $action,
            $description
        );
    }

    // PROCESS NOTIFICATIONS AND ACTIVITY
    // THROUGH A SINGLE INTERFACE

    public function processEvent(
        int $actorId,
        string $action,
        string $description,
        array $notifications = []
    ): void {

        // Validate notification information

        foreach ($notifications as $notification) {

            if (
                !is_array($notification) ||
                !isset(
                    $notification['user_id'],
                    $notification['title'],
                    $notification['message']
                )
            ) {
                throw new InvalidArgumentException(
                    'Invalid notification information.'
                );
            }

            $userId = filter_var(
                $notification['user_id'],
                FILTER_VALIDATE_INT
            );

            $type = $notification['type'] ?? 'system';

            if (
                $userId === false ||
                $userId < 1 ||
                !is_string($notification['title']) ||
                !is_string($notification['message']) ||
                trim($notification['title']) === '' ||
                trim($notification['message']) === '' ||
                !in_array(
                    $type,
                    ['trip', 'pickup', 'account', 'system'],
                    true
                )
            ) {
                throw new InvalidArgumentException(
                    'Invalid notification data.'
                );
            }
        }

        // Reuse the existing database connection

        $pdo = db();

        $ownsTransaction = !$pdo->inTransaction();

        if ($ownsTransaction) {
            $pdo->beginTransaction();
        }

        try {

            // Send all notifications

            foreach ($notifications as $notification) {

                $this->notify(
                    (int) $notification['user_id'],
                    $notification['title'],
                    $notification['message'],
                    $notification['type'] ?? 'system'
                );
            }

            // Record the activity

            $this->recordActivity(
                $actorId,
                $action,
                $description
            );

            if ($ownsTransaction) {
                $pdo->commit();
            }

        } catch (Throwable $exception) {

            if (
                $ownsTransaction &&
                $pdo->inTransaction()
            ) {
                $pdo->rollBack();
            }

            throw $exception;
        }
    }
}
