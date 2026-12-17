/**
 * User-scoped configuration stored in Apps Script UserProperties.
 */
const Config = {
  KEYS: {
    BACKEND_URL: 'IREMIND_BACKEND_URL',
    API_KEY: 'IREMIND_API_KEY',
    SENDER_LABEL: 'IREMIND_SENDER_LABEL'
  },

  getBackendUrl: function () {
    const raw = PropertiesService.getUserProperties().getProperty(this.KEYS.BACKEND_URL) || '';
    return raw.trim().replace(/\/+$/, '');
  },

  getApiKey: function () {
    return (PropertiesService.getUserProperties().getProperty(this.KEYS.API_KEY) || '').trim();
  },

  getSenderLabel: function () {
    return (PropertiesService.getUserProperties().getProperty(this.KEYS.SENDER_LABEL) || '').trim();
  },

  isConfigured: function () {
    return this.getBackendUrl() !== '' && this.getApiKey() !== '';
  },

  save: function (backendUrl, apiKey, senderLabel) {
    const props = PropertiesService.getUserProperties();
    props.setProperty(this.KEYS.BACKEND_URL, (backendUrl || '').trim().replace(/\/+$/, ''));
    props.setProperty(this.KEYS.API_KEY, (apiKey || '').trim());
    if (senderLabel !== undefined && senderLabel !== null) {
      props.setProperty(this.KEYS.SENDER_LABEL, String(senderLabel).trim());
    }
  }
};
