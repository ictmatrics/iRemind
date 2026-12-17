<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo esc($pageTitle); ?></title>
    <link rel="stylesheet" href="<?php echo esc(app_url('assets/style.css')); ?>">
</head>
<body>
    <header class="topbar">
        <div class="container topbar-inner">
            <div class="brand">iRemind</div>
            <div class="tagline">SMS Appointment Reminders for Google Calendar</div>
        </div>
    </header>
    <main class="container">
        <?php echo $content; ?>
    </main>
</body>
</html>
