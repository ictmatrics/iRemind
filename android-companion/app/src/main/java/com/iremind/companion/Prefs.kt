package com.iremind.companion

import android.content.Context

class Prefs(context: Context) {
    private val sp = context.getSharedPreferences("iremind_prefs", Context.MODE_PRIVATE)

    var serverUrl: String
        get() = sp.getString("server_url", "") ?: ""
        set(value) = sp.edit().putString("server_url", value.trim().trimEnd('/')).apply()

    var deviceToken: String
        get() = sp.getString("device_token", "") ?: ""
        set(value) = sp.edit().putString("device_token", value.trim()).apply()

    var businessName: String
        get() = sp.getString("business_name", "") ?: ""
        set(value) = sp.edit().putString("business_name", value.trim()).apply()

    var relayEnabled: Boolean
        get() = sp.getBoolean("relay_enabled", false)
        set(value) = sp.edit().putBoolean("relay_enabled", value).apply()

    var pollIntervalSeconds: Int
        get() = sp.getInt("poll_interval_seconds", 30).coerceIn(10, 300)
        set(value) = sp.edit().putInt("poll_interval_seconds", value.coerceIn(10, 300)).apply()

    fun isPaired(): Boolean = serverUrl.isNotBlank() && deviceToken.isNotBlank()

    fun clearPairing() {
        sp.edit()
            .remove("device_token")
            .remove("business_name")
            .putBoolean("relay_enabled", false)
            .apply()
    }
}
