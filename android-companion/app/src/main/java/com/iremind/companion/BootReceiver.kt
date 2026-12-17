package com.iremind.companion

import android.content.BroadcastReceiver
import android.content.Context
import android.content.Intent
import androidx.core.content.ContextCompat

class BootReceiver : BroadcastReceiver() {
    override fun onReceive(context: Context, intent: Intent) {
        if (intent.action == Intent.ACTION_BOOT_COMPLETED) {
            val prefs = Prefs(context)
            if (prefs.isPaired() && prefs.relayEnabled) {
                ContextCompat.startForegroundService(
                    context,
                    Intent(context, SmsRelayService::class.java)
                )
            }
        }
    }
}
