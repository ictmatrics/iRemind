/**
 * Entry points and UI action handlers for the iRemind Google Calendar Add-on.
 */

function onHomepage(e) {
  return Cards.buildHomepageCard();
}

function onCalendarEventOpen(e) {
  const cal = (e && e.calendar) ? e.calendar : {};
  if (!cal.id) {
    return Cards.buildHomepageCard();
  }
  return Cards.buildEventCard(cal.calendarId || 'primary', cal.id, null);
}

function onOpenSettings(e) {
  return CardService.newActionResponseBuilder()
    .setNavigation(CardService.newNavigation().pushCard(Cards.buildSettingsCard(null, null)))
    .build();
}

function onOpenTemplates(e) {
  return CardService.newActionResponseBuilder()
    .setNavigation(CardService.newNavigation().pushCard(Cards.buildTemplatesCard(null)))
    .build();
}

function onSaveSettings(e) {
  const form = (e && e.formInput) ? e.formInput : {};
  Config.save(form.backend_url, form.api_key, form.sender_label);

  const check = ApiClient.getMe();
  const msg = check.ok
    ? '✅ Connected to iRemind as ' + check.user.business_name
    : '⚠️ Saved, but connection test failed: ' + check.error;

  return CardService.newActionResponseBuilder()
    .setNavigation(CardService.newNavigation().updateCard(Cards.buildSettingsCard(msg, null)))
    .build();
}

function onGeneratePairingCode(e) {
  const res = ApiClient.generatePairingCode();
  if (!res.ok) {
    return CardService.newActionResponseBuilder()
      .setNotification(CardService.newNotification().setText('Error: ' + res.error))
      .build();
  }

  return CardService.newActionResponseBuilder()
    .setNavigation(CardService.newNavigation()
      .updateCard(Cards.buildSettingsCard('Pairing code generated. Enter it in the Android companion app.', res.pairing_code)))
    .build();
}

function onAttachMeetLink(e) {
  const params = e.parameters || {};
  try {
    const link = EventHelper.attachGoogleMeetLink(params.calendarId, params.eventId);
    const msg = link
      ? '✅ Google Meet link attached: ' + link
      : '⚠️ Google Meet link requested; refresh in a moment.';
    return CardService.newActionResponseBuilder()
      .setNavigation(CardService.newNavigation()
        .updateCard(Cards.buildEventCard(params.calendarId, params.eventId, msg)))
      .build();
  } catch (err) {
    return CardService.newActionResponseBuilder()
      .setNotification(CardService.newNotification().setText('Could not create Meet link: ' + err.message))
      .build();
  }
}

function onSyncAttendanceToCalendar(e) {
  const params = e.parameters || {};
  try {
    EventHelper.syncAttendanceBadge(params.calendarId, params.eventId, params.status, params.note);
    ApiClient.markEventSynced(params.eventId);
    return CardService.newActionResponseBuilder()
      .setNavigation(CardService.newNavigation()
        .updateCard(Cards.buildEventCard(params.calendarId, params.eventId, '✅ Calendar event updated with attendance status.')))
      .build();
  } catch (err) {
    return CardService.newActionResponseBuilder()
      .setNotification(CardService.newNotification().setText('Sync failed: ' + err.message))
      .build();
  }
}

function onScheduleReminders(e) {
  const params = e.parameters || {};
  const form = (e && e.formInput) ? e.formInput : {};
  const formInputs = (e && e.commonEventObject && e.commonEventObject.formInputs) ? e.commonEventObject.formInputs : {};

  const details = EventHelper.getEventDetails(params.calendarId, params.eventId);

  // Extract multi-select checkbox values cleanly
  const schedules = [];
  if (formInputs.reminder_offsets && formInputs.reminder_offsets.stringInputs) {
    const values = formInputs.reminder_offsets.stringInputs.value || [];
    for (var i = 0; i < values.length; i++) {
      var mins = parseInt(values[i], 10);
      if (!isNaN(mins)) {
        schedules.push({ offset_minutes: mins });
      }
    }
  } else if (form.reminder_offsets) {
    const singleMins = parseInt(String(form.reminder_offsets), 10);
    if (!isNaN(singleMins)) {
      schedules.push({ offset_minutes: singleMins });
    }
  }

  const customSendAt = (form.custom_send_at || '').trim();
  if (customSendAt !== '') {
    schedules.push({ send_at: customSendAt, label: 'Custom delivery time' });
  }

  if (schedules.length === 0) {
    return CardService.newActionResponseBuilder()
      .setNotification(CardService.newNotification().setText('Select at least one reminder time or enter a custom delivery time.'))
      .build();
  }

  const payload = {
    event: {
      google_event_id: details.googleEventId,
      calendar_id: details.calendarId,
      title: details.title,
      client_name: (form.client_name || '').trim(),
      client_phone: (form.client_phone || '').trim(),
      client_email: details.clientEmail,
      start_time: details.startTime,
      end_time: details.endTime,
      event_timezone: details.eventTimezone,
      location: details.location,
      maps_link: details.mapsLink,
      video_link: details.videoLink,
      instructions: (form.instructions || '').trim()
    },
    template_id: form.template_id ? parseInt(String(form.template_id), 10) : null,
    custom_message: (form.custom_message || '').trim(),
    sender_label: (form.sender_label || '').trim(),
    schedules: schedules
  };

  const res = ApiClient.scheduleReminders(payload);
  if (!res.ok) {
    return CardService.newActionResponseBuilder()
      .setNotification(CardService.newNotification().setText('Error: ' + res.error))
      .build();
  }

  const count = (res.created_reminders || []).length;
  return CardService.newActionResponseBuilder()
    .setNavigation(CardService.newNavigation()
      .updateCard(Cards.buildEventCard(params.calendarId, params.eventId, '✅ Scheduled ' + count + ' SMS reminder(s).')))
    .build();
}

function onCancelReminder(e) {
  const params = e.parameters || {};
  const res = ApiClient.cancelReminder(params.reminderId);
  const msg = res.ok ? '✅ Reminder cancelled.' : '⚠️ ' + res.error;
  return CardService.newActionResponseBuilder()
    .setNavigation(CardService.newNavigation()
      .updateCard(Cards.buildEventCard(params.calendarId, params.eventId, msg)))
    .build();
}

function onCreateTemplate(e) {
  const form = (e && e.formInput) ? e.formInput : {};
  const res = ApiClient.createTemplate((form.tpl_name || '').trim(), (form.tpl_body || '').trim(), false);
  const msg = res.ok ? '✅ Template saved.' : '⚠️ ' + res.error;
  return CardService.newActionResponseBuilder()
    .setNavigation(CardService.newNavigation().updateCard(Cards.buildTemplatesCard(msg)))
    .build();
}

function onDeleteTemplate(e) {
  const params = e.parameters || {};
  const res = ApiClient.deleteTemplate(params.templateId);
  const msg = res.ok ? '✅ Template deleted.' : '⚠️ ' + res.error;
  return CardService.newActionResponseBuilder()
    .setNavigation(CardService.newNavigation().updateCard(Cards.buildTemplatesCard(msg)))
    .build();
}
