/**
 * Google Workspace CardService UI builders for the iRemind Calendar sidebar.
 */
const Cards = {
  buildHomepageCard: function () {
    const card = CardService.newCardBuilder()
      .setHeader(CardService.newCardHeader()
        .setTitle('iRemind')
        .setSubtitle('SMS Appointment Reminders via Android Phone'));

    if (!Config.isConfigured()) {
      const setupSection = CardService.newCardSection()
        .setHeader('Get Started')
        .addWidget(CardService.newTextParagraph()
          .setText('Connect iRemind to your backend server to start scheduling automated SMS reminders from Google Calendar.'))
        .addWidget(CardService.newTextButton()
          .setText('Open Settings')
          .setTextButtonStyle(CardService.TextButtonStyle.FILLED)
          .setOnClickAction(CardService.newAction().setFunctionName('onOpenSettings')));
      card.addSection(setupSection);
      return card.build();
    }

    const me = ApiClient.getMe();
    const statusSection = CardService.newCardSection().setHeader('Connection Status');

    if (!me.ok) {
      statusSection.addWidget(CardService.newTextParagraph().setText('⚠️ ' + me.error));
    } else {
      const user = me.user;
      const phoneState = !user.device_paired
        ? 'Not paired yet'
        : (user.device_online ? 'Online (' + user.device_name + ')' : 'Paired / Idle (' + user.device_name + ')');

      statusSection.addWidget(CardService.newDecoratedText()
        .setTopLabel('Business / Sender')
        .setText(user.business_name + ' (' + user.sender_label + ')'));
      statusSection.addWidget(CardService.newDecoratedText()
        .setTopLabel('Android Phone Bridge')
        .setText(phoneState));
    }

    statusSection.addWidget(CardService.newTextParagraph()
      .setText('Select any appointment in Google Calendar to schedule SMS reminders, attach Google Maps or Meet links, and track client confirmations.'));

    const navSection = CardService.newCardSection()
      .addWidget(CardService.newButtonSet()
        .addButton(CardService.newTextButton()
          .setText('Message Templates')
          .setOnClickAction(CardService.newAction().setFunctionName('onOpenTemplates')))
        .addButton(CardService.newTextButton()
          .setText('Settings & Phone')
          .setOnClickAction(CardService.newAction().setFunctionName('onOpenSettings'))));

    card.addSection(statusSection).addSection(navSection);
    return card.build();
  },

  buildEventCard: function (calendarId, eventId, noticeMessage) {
    if (!Config.isConfigured()) {
      return this.buildSettingsCard('Connect your iRemind server first.');
    }

    const details = EventHelper.getEventDetails(calendarId, eventId);
    const me = ApiClient.getMe();
    const state = ApiClient.getEventState(details.googleEventId);

    const card = CardService.newCardBuilder()
      .setHeader(CardService.newCardHeader()
        .setTitle(details.title)
        .setSubtitle('iRemind SMS Scheduler'));

    if (noticeMessage) {
      card.addSection(CardService.newCardSection()
        .addWidget(CardService.newTextParagraph().setText(noticeMessage)));
    }

    if (!me.ok) {
      card.addSection(CardService.newCardSection()
        .addWidget(CardService.newTextParagraph().setText('⚠️ ' + me.error)));
      return card.build();
    }

    const user = me.user;
    const templates = me.templates || [];
    const appointment = (state.ok && state.appointment) ? state.appointment : null;
    const existingReminders = (state.ok && state.reminders) ? state.reminders : [];

    // 1. Attendance & Links Section
    const infoSection = CardService.newCardSection().setHeader('Appointment & Links');
    const attendanceStatus = appointment ? String(appointment.attendance_status || 'pending').toUpperCase() : 'NOT SCHEDULED';
    infoSection.addWidget(CardService.newDecoratedText()
      .setTopLabel('Attendance Status')
      .setText(attendanceStatus));

    if (appointment && state.rsvp_url) {
      infoSection.addWidget(CardService.newDecoratedText()
        .setTopLabel('Client Confirm / Cancel Link')
        .setText(state.rsvp_url)
        .setWrapText(true));

      if (appointment.attendance_status !== 'pending') {
        infoSection.addWidget(CardService.newTextButton()
          .setText('Sync [' + attendanceStatus + '] to Event')
          .setOnClickAction(CardService.newAction()
            .setFunctionName('onSyncAttendanceToCalendar')
            .setParameters({
              calendarId: calendarId,
              eventId: eventId,
              status: String(appointment.attendance_status),
              note: String(appointment.attendance_note || '')
            })));
      }
    }

    if (details.mapsLink) {
      infoSection.addWidget(CardService.newDecoratedText()
        .setTopLabel('Google Maps Navigation')
        .setText(details.location || 'Directions Link')
        .setOpenLink(CardService.newOpenLink().setUrl(details.mapsLink)));
    }

    if (details.videoLink) {
      infoSection.addWidget(CardService.newDecoratedText()
        .setTopLabel('Video Meeting Link')
        .setText(details.videoLink)
        .setWrapText(true)
        .setOpenLink(CardService.newOpenLink().setUrl(details.videoLink)));
    } else {
      infoSection.addWidget(CardService.newTextButton()
        .setText('Generate & Attach Google Meet Link')
        .setOnClickAction(CardService.newAction()
          .setFunctionName('onAttachMeetLink')
          .setParameters({ calendarId: calendarId, eventId: eventId })));
    }

    card.addSection(infoSection);

    // 2. Schedule New Reminders Section
    const formSection = CardService.newCardSection().setHeader('Schedule SMS Reminders');

    formSection.addWidget(CardService.newTextInput()
      .setFieldName('client_phone')
      .setTitle('Client Phone Number (with country code)')
      .setValue((appointment && appointment.client_phone) || details.detectedPhone || '')
      .setHint('Example: +15551234567'));

    formSection.addWidget(CardService.newTextInput()
      .setFieldName('client_name')
      .setTitle('Client Name')
      .setValue((appointment && appointment.client_name) || details.clientName || ''));

    formSection.addWidget(CardService.newTextInput()
      .setFieldName('sender_label')
      .setTitle('Sender Name / Label')
      .setValue(Config.getSenderLabel() || user.sender_label || 'iRemind'));

    formSection.addWidget(CardService.newTextInput()
      .setFieldName('instructions')
      .setTitle('Special Instructions (optional)')
      .setMultiline(true)
      .setValue((appointment && appointment.instructions) || ''));

    // Template Dropdown
    const templateSelect = CardService.newSelectionInput()
      .setType(CardService.SelectionInputType.DROPDOWN)
      .setTitle('Message Template')
      .setFieldName('template_id');

    templateSelect.addItem('-- Custom Message Below --', '', templates.length === 0);
    for (var i = 0; i < templates.length; i++) {
      var tpl = templates[i];
      templateSelect.addItem(tpl.name, String(tpl.id), i === 0);
    }
    formSection.addWidget(templateSelect);

    formSection.addWidget(CardService.newTextInput()
      .setFieldName('custom_message')
      .setTitle('Custom Message Override (optional)')
      .setMultiline(true)
      .setHint('Leave blank to use selected template. Placeholders: {{client_name}}, {{event_title}}, {{date}}, {{time}}, {{location}}, {{maps_link}}, {{video_link}}, {{rsvp_link}}, {{instructions}}, {{sender_name}}'));

    // Multiple reminder presets
    const offsetsInput = CardService.newSelectionInput()
      .setType(CardService.SelectionInputType.CHECK_BOX)
      .setTitle('When to Send Reminders')
      .setFieldName('reminder_offsets')
      .addItem('24 hours before', '1440', true)
      .addItem('2 hours before', '120', false)
      .addItem('1 hour before', '60', true)
      .addItem('30 minutes before', '30', false);
    formSection.addWidget(offsetsInput);

    formSection.addWidget(CardService.newTextInput()
      .setFieldName('custom_send_at')
      .setTitle('Exact Custom Delivery Time (optional, ISO / YYYY-MM-DD HH:MM)')
      .setHint('Example: 2026-12-18 09:30'));

    formSection.addWidget(CardService.newTextButton()
      .setText('Save & Schedule Reminders')
      .setTextButtonStyle(CardService.TextButtonStyle.FILLED)
      .setOnClickAction(CardService.newAction()
        .setFunctionName('onScheduleReminders')
        .setParameters({ calendarId: calendarId, eventId: eventId })));

    card.addSection(formSection);

    // 3. Existing Scheduled / Sent Reminders
    if (existingReminders.length > 0) {
      const listSection = CardService.newCardSection().setHeader('Scheduled & Sent Reminders');
      for (var r = 0; r < existingReminders.length; r++) {
        var rem = existingReminders[r];
        var label = (rem.offset_label || 'Scheduled') + ' • ' + String(rem.status).toUpperCase();
        var widget = CardService.newDecoratedText()
          .setTopLabel(label)
          .setText(rem.send_at + ' UTC → ' + rem.recipient_phone)
          .setWrapText(true);

        if (rem.status === 'scheduled' || rem.status === 'queued') {
          widget.setButton(CardService.newTextButton()
            .setText('Cancel')
            .setOnClickAction(CardService.newAction()
              .setFunctionName('onCancelReminder')
              .setParameters({
                calendarId: calendarId,
                eventId: eventId,
                reminderId: String(rem.id)
              })));
        }
        listSection.addWidget(widget);
      }
      card.addSection(listSection);
    }

    return card.build();
  },

  buildTemplatesCard: function (noticeMessage) {
    const res = ApiClient.listTemplates();
    const card = CardService.newCardBuilder()
      .setHeader(CardService.newCardHeader()
        .setTitle('Message Templates')
        .setSubtitle('Reusable SMS templates'));

    if (noticeMessage) {
      card.addSection(CardService.newCardSection()
        .addWidget(CardService.newTextParagraph().setText(noticeMessage)));
    }

    const createSection = CardService.newCardSection().setHeader('Create New Template')
      .addWidget(CardService.newTextInput()
        .setFieldName('tpl_name')
        .setTitle('Template Name')
        .setHint('e.g., Dental Checkup 24h'))
      .addWidget(CardService.newTextInput()
        .setFieldName('tpl_body')
        .setTitle('Message Body')
        .setMultiline(true)
        .setHint('Placeholders: {{sender_name}}, {{client_name}}, {{event_title}}, {{date}}, {{time}}, {{location}}, {{maps_link}}, {{video_link}}, {{instructions}}, {{rsvp_link}}'))
      .addWidget(CardService.newTextButton()
        .setText('Save Template')
        .setTextButtonStyle(CardService.TextButtonStyle.FILLED)
        .setOnClickAction(CardService.newAction().setFunctionName('onCreateTemplate')));
    card.addSection(createSection);

    const listSection = CardService.newCardSection().setHeader('Saved Templates');
    if (!res.ok) {
      listSection.addWidget(CardService.newTextParagraph().setText('⚠️ ' + res.error));
    } else if (!res.templates || res.templates.length === 0) {
      listSection.addWidget(CardService.newTextParagraph().setText('No saved templates yet.'));
    } else {
      for (var i = 0; i < res.templates.length; i++) {
        var tpl = res.templates[i];
        listSection.addWidget(CardService.newDecoratedText()
          .setTopLabel(tpl.name)
          .setText(tpl.body)
          .setWrapText(true)
          .setButton(CardService.newTextButton()
            .setText('Delete')
            .setOnClickAction(CardService.newAction()
              .setFunctionName('onDeleteTemplate')
              .setParameters({ templateId: String(tpl.id) }))));
      }
    }

    card.addSection(listSection);
    return card.build();
  },

  buildSettingsCard: function (noticeMessage, pairingCode) {
    const card = CardService.newCardBuilder()
      .setHeader(CardService.newCardHeader()
        .setTitle('iRemind Settings')
        .setSubtitle('Backend & Android Phone Pairing'));

    if (noticeMessage) {
      card.addSection(CardService.newCardSection()
        .addWidget(CardService.newTextParagraph().setText(noticeMessage)));
    }

    const connSection = CardService.newCardSection().setHeader('Server Connection')
      .addWidget(CardService.newTextInput()
        .setFieldName('backend_url')
        .setTitle('iRemind Backend URL')
        .setValue(Config.getBackendUrl())
        .setHint('https://iremind.yourdomain.com'))
      .addWidget(CardService.newTextInput()
        .setFieldName('api_key')
        .setTitle('API Key')
        .setValue(Config.getApiKey())
        .setHint('irm_...'))
      .addWidget(CardService.newTextInput()
        .setFieldName('sender_label')
        .setTitle('Default Sender Label')
        .setValue(Config.getSenderLabel())
        .setHint('Your Business Name'))
      .addWidget(CardService.newTextButton()
        .setText('Save Settings')
        .setTextButtonStyle(CardService.TextButtonStyle.FILLED)
        .setOnClickAction(CardService.newAction().setFunctionName('onSaveSettings')));

    card.addSection(connSection);

    if (Config.isConfigured()) {
      const pairSection = CardService.newCardSection().setHeader('Android Phone Pairing');
      if (pairingCode) {
        pairSection.addWidget(CardService.newDecoratedText()
          .setTopLabel('Enter this code in the iRemind Android App (valid 30 mins)')
          .setText(pairingCode));
      }
      pairSection.addWidget(CardService.newTextButton()
        .setText('Generate Phone Pairing Code')
        .setOnClickAction(CardService.newAction().setFunctionName('onGeneratePairingCode')));
      card.addSection(pairSection);
    }

    return card.build();
  }
};
