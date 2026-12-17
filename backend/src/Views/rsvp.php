<?php
$tz = (string) ($appointment['event_timezone'] ?: 'UTC');
$formattedStart = format_event_time((string) $appointment['start_time'], $tz);
$status = (string) ($appointment['attendance_status'] ?? 'pending');
?>
<section class="card rsvp-card">
    <div class="rsvp-header">
        <div class="muted small"><?php echo esc((string) $appointment['business_name']); ?></div>
        <h1><?php echo esc((string) $appointment['title']); ?></h1>
        <span class="badge badge-<?php echo esc($status); ?>"><?php echo esc(ucfirst($status)); ?></span>
    </div>

    <?php if (!empty($feedback)) { ?>
        <div class="alert alert-info mt-16"><?php echo esc($feedback); ?></div>
    <?php } ?>

    <div class="details-list mt-16">
        <div class="detail-row">
            <strong>When:</strong>
            <span><?php echo esc($formattedStart); ?> (<?php echo esc($tz); ?>)</span>
        </div>

        <?php if (!empty($appointment['location'])) { ?>
            <div class="detail-row">
                <strong>Location:</strong>
                <span><?php echo esc((string) $appointment['location']); ?></span>
            </div>
        <?php } ?>

        <?php if (!empty($appointment['instructions'])) { ?>
            <div class="detail-row">
                <strong>Instructions:</strong>
                <span><?php echo nl2br(esc((string) $appointment['instructions'])); ?></span>
            </div>
        <?php } ?>
    </div>

    <div class="link-actions mt-16">
        <?php if (!empty($appointment['maps_link'])) { ?>
            <a class="btn btn-secondary" href="<?php echo esc((string) $appointment['maps_link']); ?>" target="_blank" rel="noopener noreferrer">Open in Google Maps</a>
        <?php } ?>
        <?php if (!empty($appointment['video_link'])) { ?>
            <a class="btn btn-secondary" href="<?php echo esc((string) $appointment['video_link']); ?>" target="_blank" rel="noopener noreferrer">Join Video Meeting</a>
        <?php } ?>
    </div>

    <form method="post" class="stack mt-20">
        <label>
            <span>Optional Note for <?php echo esc((string) $appointment['business_name']); ?></span>
            <textarea name="note" rows="2" placeholder="Running 5 mins late, parking question, etc."><?php echo esc((string) ($appointment['attendance_note'] ?? '')); ?></textarea>
        </label>
        <div class="btn-row">
            <button type="submit" name="action" value="confirmed" class="btn btn-confirm">Confirm Attendance</button>
            <button type="submit" name="action" value="cancelled" class="btn btn-cancel">Cancel Appointment</button>
        </div>
    </form>
</section>
