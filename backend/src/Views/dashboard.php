<?php if (!empty($notice)) { ?>
    <div class="alert alert-info"><?php echo esc($notice); ?></div>
<?php } ?>

<?php if ($user === null) { ?>
    <section class="card">
        <h1>Welcome to iRemind</h1>
        <p class="muted">Create your business account to generate your Google Calendar Add-on API Key and Android Phone Pairing Code.</p>
        <form method="post" class="stack">
            <input type="hidden" name="action" value="create_account">
            <label>
                <span>Google Account Email</span>
                <input type="email" name="email" required placeholder="you@yourbusiness.com">
            </label>
            <label>
                <span>Business Name</span>
                <input type="text" name="business_name" required placeholder="Acme Dental Clinic">
            </label>
            <label>
                <span>Sender Label (shown in SMS)</span>
                <input type="text" name="sender_label" required placeholder="Acme Dental">
            </label>
            <label>
                <span>Default Timezone</span>
                <input type="text" name="timezone" value="UTC" placeholder="America/New_York">
            </label>
            <button type="submit" class="btn btn-primary">Initialize iRemind Account</button>
        </form>
    </section>
<?php } else { ?>
    <?php
    $isOnline = false;
    if (!empty($user['device_last_seen_at'])) {
        $seen = strtotime((string) $user['device_last_seen_at'] . ' UTC');
        $isOnline = ($seen !== false && (time() - $seen) <= 180);
    }
    ?>
    <div class="grid-2">
        <section class="card">
            <h2>1. Google Calendar Add-on Connection</h2>
            <p class="muted">Paste these into the iRemind sidebar &rarr; Settings inside Google Calendar.</p>
            <div class="kv">
                <div class="kv-label">Backend URL</div>
                <code class="code-box"><?php echo esc(app_url()); ?></code>
            </div>
            <div class="kv">
                <div class="kv-label">API Key</div>
                <code class="code-box"><?php echo esc((string) $user['api_key']); ?></code>
            </div>
            <form method="post" class="stack mt-16">
                <input type="hidden" name="action" value="update_profile">
                <label>
                    <span>Business Name</span>
                    <input type="text" name="business_name" value="<?php echo esc((string) $user['business_name']); ?>" required>
                </label>
                <label>
                    <span>Sender Label</span>
                    <input type="text" name="sender_label" value="<?php echo esc((string) $user['sender_label']); ?>" required>
                </label>
                <label>
                    <span>Timezone</span>
                    <input type="text" name="timezone" value="<?php echo esc((string) $user['timezone']); ?>" required>
                </label>
                <button type="submit" class="btn btn-secondary">Save Profile</button>
            </form>
        </section>

        <section class="card">
            <h2>2. Android Phone SMS Bridge</h2>
            <div class="status-row">
                <span>Phone Status:</span>
                <?php if (empty($user['device_token'])) { ?>
                    <span class="badge badge-warn">Not Paired</span>
                <?php } elseif ($isOnline) { ?>
                    <span class="badge badge-ok">Online &bull; <?php echo esc((string) $user['device_name']); ?></span>
                <?php } else { ?>
                    <span class="badge badge-muted">Paired (Idle) &bull; <?php echo esc((string) $user['device_name']); ?></span>
                <?php } ?>
            </div>
            <?php if (!empty($user['device_last_seen_at'])) { ?>
                <p class="muted small">Last heartbeat (UTC): <?php echo esc((string) $user['device_last_seen_at']); ?></p>
            <?php } ?>

            <div class="pairing-box mt-16">
                <div class="kv-label">Phone Pairing Code</div>
                <?php if (!empty($user['pairing_code'])) { ?>
                    <div class="pairing-code"><?php echo esc((string) $user['pairing_code']); ?></div>
                    <div class="muted small">Expires (UTC): <?php echo esc((string) $user['pairing_code_expires_at']); ?></div>
                <?php } else { ?>
                    <div class="muted small">No active pairing code. Generate one to pair a phone.</div>
                <?php } ?>
                <form method="post" class="mt-12">
                    <input type="hidden" name="action" value="new_pairing_code">
                    <button type="submit" class="btn btn-primary">Generate New Pairing Code</button>
                </form>
            </div>
        </section>
    </div>

    <section class="card mt-20">
        <h2>Recent SMS Reminder Queue</h2>
        <?php if ($reminders === []) { ?>
            <p class="muted">No reminders scheduled yet. Open any event in Google Calendar and schedule one from the iRemind sidebar.</p>
        <?php } else { ?>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Appointment</th>
                            <th>Phone</th>
                            <th>Send At (UTC)</th>
                            <th>Status</th>
                            <th>Attendance</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($reminders as $rem) { ?>
                            <tr>
                                <td><?php echo esc((string) $rem['appointment_title']); ?></td>
                                <td><?php echo esc((string) $rem['recipient_phone']); ?></td>
                                <td><?php echo esc((string) $rem['send_at']); ?></td>
                                <td><span class="badge badge-<?php echo esc((string) $rem['status']); ?>"><?php echo esc((string) $rem['status']); ?></span></td>
                                <td><span class="badge badge-<?php echo esc((string) $rem['attendance_status']); ?>"><?php echo esc((string) $rem['attendance_status']); ?></span></td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
            </div>
        <?php } ?>
    </section>
<?php } ?>
