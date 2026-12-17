<?php

declare(strict_types=1);

namespace IRemind\Controllers;

use IRemind\Models\AppointmentModel;
use IRemind\Models\ReminderModel;
use IRemind\Models\TemplateModel;
use IRemind\Models\UserModel;

final class SetupController
{
    public function __construct(
        private readonly UserModel $users,
        private readonly TemplateModel $templates,
        private readonly AppointmentModel $appointments,
        private readonly ReminderModel $reminders
    ) {
    }

    public function index(): void
    {
        $user = $this->users->findFirst();
        $notice = null;

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $action = trim((string) ($_POST['action'] ?? ''));

            if ($action === 'create_account' && $user === null) {
                $email = trim((string) ($_POST['email'] ?? ''));
                $businessName = trim((string) ($_POST['business_name'] ?? 'My Business'));
                $senderLabel = trim((string) ($_POST['sender_label'] ?? $businessName));
                $timezone = trim((string) ($_POST['timezone'] ?? 'UTC'));

                if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) !== false) {
                    $user = $this->users->create($email, $businessName, $senderLabel, $timezone);
                    $notice = 'Account created! Copy your API Key into the Google Calendar Add-on and pair your Android phone below.';
                } else {
                    $notice = 'Please enter a valid email address.';
                }
            } elseif ($action === 'new_pairing_code' && $user !== null) {
                $this->users->generatePairingCode((int) $user['id'], 30);
                $user = $this->users->findById((int) $user['id']);
                $notice = 'Fresh 30-minute Android pairing code generated.';
            } elseif ($action === 'update_profile' && $user !== null) {
                $businessName = trim((string) ($_POST['business_name'] ?? $user['business_name']));
                $senderLabel = trim((string) ($_POST['sender_label'] ?? $user['sender_label']));
                $timezone = trim((string) ($_POST['timezone'] ?? $user['timezone']));
                $user = $this->users->updateProfile((int) $user['id'], $businessName, $senderLabel, $timezone);
                $notice = 'Business profile updated.';
            }
        }

        $recentReminders = $user !== null ? $this->reminders->listRecentByUser((int) $user['id'], 20) : [];
        $recentAppointments = $user !== null ? $this->appointments->listRecentByUser((int) $user['id'], 15) : [];
        $templates = $user !== null ? $this->templates->listByUser((int) $user['id']) : [];

        render_view('dashboard', [
            'pageTitle' => 'iRemind Dashboard & Setup',
            'user' => $user,
            'notice' => $notice,
            'reminders' => $recentReminders,
            'appointments' => $recentAppointments,
            'templates' => $templates,
        ]);
    }
}
