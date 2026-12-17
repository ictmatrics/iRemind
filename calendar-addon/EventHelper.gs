/**
 * Helpers for reading and updating Google Calendar events via Advanced Calendar API v3.
 */
const EventHelper = {
  getEventDetails: function (calendarId, eventId) {
    const calId = calendarId || 'primary';
    const raw = Calendar.Events.get(calId, eventId);

    const startTime = (raw.start && (raw.start.dateTime || raw.start.date)) || '';
    const endTime = (raw.end && (raw.end.dateTime || raw.end.date)) || '';
    const eventTimezone = (raw.start && raw.start.timeZone) || Session.getScriptTimeZone() || 'UTC';
    const location = raw.location || '';
    const description = raw.description || '';
    const title = raw.summary || 'Untitled Appointment';

    const videoLink = this.extractVideoLink(raw);
    const mapsLink = this.buildMapsLink(location);
    const detectedPhone = this.extractPhoneNumber(title + '\n' + description + '\n' + location);
    const primaryGuest = this.extractPrimaryGuest(raw);

    return {
      calendarId: calId,
      googleEventId: raw.id,
      title: title,
      startTime: startTime,
      endTime: endTime,
      eventTimezone: eventTimezone,
      location: location,
      mapsLink: mapsLink,
      videoLink: videoLink,
      description: description,
      detectedPhone: detectedPhone,
      clientName: primaryGuest.name,
      clientEmail: primaryGuest.email
    };
  },

  extractPhoneNumber: function (text) {
    if (!text) {
      return '';
    }
    const match = String(text).match(/(?:\+?\d[\d\s\-().]{6,}\d)/);
    return match ? match[0].trim() : '';
  },

  extractVideoLink: function (rawEvent) {
    if (rawEvent.hangoutLink) {
      return rawEvent.hangoutLink;
    }
    if (rawEvent.conferenceData && Array.isArray(rawEvent.conferenceData.entryPoints)) {
      for (var i = 0; i < rawEvent.conferenceData.entryPoints.length; i++) {
        var ep = rawEvent.conferenceData.entryPoints[i];
        if (ep.entryPointType === 'video' && ep.uri) {
          return ep.uri;
        }
      }
    }
    return '';
  },

  extractPrimaryGuest: function (rawEvent) {
    const attendees = rawEvent.attendees || [];
    for (var i = 0; i < attendees.length; i++) {
      var att = attendees[i];
      if (!att.self && att.email) {
        return {
          name: att.displayName || att.email.split('@')[0],
          email: att.email
        };
      }
    }
    return { name: '', email: '' };
  },

  buildMapsLink: function (location) {
    const loc = (location || '').trim();
    if (!loc) {
      return '';
    }
    if (/^https?:\/\//i.test(loc)) {
      return loc;
    }
    return 'https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent(loc);
  },

  /**
   * Automatically generates and attaches a Google Meet link to the Calendar event.
   */
  attachGoogleMeetLink: function (calendarId, eventId) {
    const calId = calendarId || 'primary';
    const patch = {
      conferenceData: {
        createRequest: {
          requestId: 'iremind-' + Utilities.getUuid(),
          conferenceSolutionKey: { type: 'hangoutsMeet' }
        }
      }
    };
    const updated = Calendar.Events.patch(patch, calId, eventId, { conferenceDataVersion: 1 });
    return this.extractVideoLink(updated);
  },

  /**
   * Updates the Calendar event title prefix with [CONFIRMED] or [CANCELLED] without deleting the event.
   */
  syncAttendanceBadge: function (calendarId, eventId, status, note) {
    const calId = calendarId || 'primary';
    const raw = Calendar.Events.get(calId, eventId);
    const cleanTitle = (raw.summary || 'Appointment').replace(/^\[(CONFIRMED|CANCELLED)\]\s*/i, '');
    const badge = status === 'confirmed' ? '[CONFIRMED] ' : (status === 'cancelled' ? '[CANCELLED] ' : '');
    const newTitle = badge + cleanTitle;

    let newDesc = raw.description || '';
    const statusLine = 'iRemind Attendance: ' + status.toUpperCase() + (note ? ' (' + note + ')' : '');
    if (/^iRemind Attendance:.*$/m.test(newDesc)) {
      newDesc = newDesc.replace(/^iRemind Attendance:.*$/m, statusLine);
    } else {
      newDesc = (newDesc ? newDesc + '\n\n' : '') + statusLine;
    }

    Calendar.Events.patch({ summary: newTitle, description: newDesc }, calId, eventId);
  }
};
