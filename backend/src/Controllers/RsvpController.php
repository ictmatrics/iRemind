<?php

declare(strict_types=1);

namespace IRemind\Controllers;

use IRemind\Models\AppointmentModel;

final class RsvpController
{
    public function __construct(private readonly AppointmentModel $appointments)
    {
    }

    public function show(string $token): void
    {
        $appointment = $this->appointments->findByRsvpToken($token);
        if ($appointment === null) {
            render_view('error', [
                'pageTitle' => 'Appointment Not Found - iRemind',
                'heading' => 'Appointment Not Found',
                'message' => 'This reminder link is invalid or has expired.',
            ], 404);
            return;
        }

        render_view('rsvp', [
            'pageTitle' => (string) $appointment['title'] . ' - ' . (string) $appointment['business_name'],
            'appointment' => $appointment,
            'feedback' => null,
        ]);
    }

    public function respond(string $token): void
    {
        $action = strtolower(trim((string) ($_POST['action'] ?? '')));
        $note = trim((string) ($_POST['note'] ?? ''));

        if (!in_array($action, ['confirmed', 'cancelled'], true)) {
            $this->show($token);
            return;
        }

        $updated = $this->appointments->recordAttendanceResponse($token, $action, $note);
        if ($updated === null) {
            render_view('error', [
                'pageTitle' => 'Appointment Not Found - iRemind',
                'heading' => 'Appointment Not Found',
                'message' => 'Unable to locate this appointment.',
            ], 404);
            return;
        }

        $feedback = $action === 'confirmed'
            ? 'Thank you! Your appointment has been confirmed.'
            : 'Your appointment has been marked as cancelled. No further reminders will be sent.';

        render_view('rsvp', [
            'pageTitle' => (string) $updated['title'] . ' - ' . (string) $updated['business_name'],
            'appointment' => $updated,
            'feedback' => $feedback,
        ]);
    }
}
