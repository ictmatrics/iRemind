/**
 * HTTP client for communicating with the iRemind PHP backend.
 */
const ApiClient = {
  request: function (method, path, payload) {
    const baseUrl = Config.getBackendUrl();
    const apiKey = Config.getApiKey();

    if (!baseUrl || !apiKey) {
      return { ok: false, error: 'iRemind is not connected yet. Open Settings to enter your Backend URL and API Key.' };
    }

    const options = {
      method: method.toLowerCase(),
      contentType: 'application/json',
      muteHttpExceptions: true,
      headers: {
        Authorization: 'Bearer ' + apiKey,
        'X-IRemind-Key': apiKey
      }
    };

    if (payload !== undefined && payload !== null) {
      options.payload = JSON.stringify(payload);
    }

    try {
      const response = UrlFetchApp.fetch(baseUrl + path, options);
      const code = response.getResponseCode();
      const text = response.getContentText();
      let json = {};
      try {
        json = text ? JSON.parse(text) : {};
      } catch (parseErr) {
        return { ok: false, error: 'Invalid JSON response from server (HTTP ' + code + ').' };
      }
      if (code >= 400) {
        return { ok: false, error: json.error || ('Request failed with HTTP ' + code) };
      }
      return json;
    } catch (err) {
      return { ok: false, error: 'Network error reaching iRemind backend: ' + err.message };
    }
  },

  getMe: function () {
    return this.request('GET', '/api/calendar/me');
  },

  updateProfile: function (businessName, senderLabel, timezone) {
    return this.request('POST', '/api/calendar/profile', {
      business_name: businessName,
      sender_label: senderLabel,
      timezone: timezone
    });
  },

  generatePairingCode: function () {
    return this.request('POST', '/api/calendar/pairing-code', {});
  },

  listTemplates: function () {
    return this.request('GET', '/api/calendar/templates');
  },

  createTemplate: function (name, body, isDefault) {
    return this.request('POST', '/api/calendar/templates', {
      name: name,
      body: body,
      is_default: Boolean(isDefault)
    });
  },

  deleteTemplate: function (templateId) {
    return this.request('DELETE', '/api/calendar/templates/' + encodeURIComponent(String(templateId)));
  },

  getEventState: function (googleEventId) {
    return this.request('GET', '/api/calendar/events/' + encodeURIComponent(String(googleEventId)));
  },

  scheduleReminders: function (payload) {
    return this.request('POST', '/api/calendar/reminders', payload);
  },

  cancelReminder: function (reminderId) {
    return this.request('DELETE', '/api/calendar/reminders/' + encodeURIComponent(String(reminderId)));
  },

  markEventSynced: function (googleEventId) {
    return this.request('POST', '/api/calendar/events/' + encodeURIComponent(String(googleEventId)) + '/synced', {});
  }
};
