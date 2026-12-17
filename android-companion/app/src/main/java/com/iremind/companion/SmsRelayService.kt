package com.iremind.companion

import android.app.Notification
import android.app.NotificationChannel
import android.app.NotificationManager
import android.app.PendingIntent
import android.app.Service
import android.content.Intent
import android.os.Build
import android.os.IBinder
import androidx.core.app.NotificationCompat
import java.util.concurrent.Executors
import java.util.concurrent.ScheduledExecutorService
import java.util.concurrent.TimeUnit

class SmsRelayService : Service() {

    private var scheduler: ScheduledExecutorService? = null
    private lateinit var prefs: Prefs

    override fun onCreate() {
        super.onCreate()
        prefs = Prefs(this)
        createNotificationChannel()
    }

    override fun onStartCommand(intent: Intent?, flags: Int, startId: Int): Int {
        if (!prefs.isPaired()) {
            stopSelf()
            return START_NOT_STICKY
        }

        startForeground(NOTIFICATION_ID, buildNotification("iRemind SMS Relay active"))
        startPollingLoop()
        return START_STICKY
    }

    private fun startPollingLoop() {
        scheduler?.shutdownNow()
        val interval = prefs.pollIntervalSeconds.toLong()
        scheduler = Executors.newSingleThreadScheduledExecutor().also { exec ->
            exec.scheduleWithFixedDelay({
                pollAndSendOnce()
            }, 0L, interval, TimeUnit.SECONDS)
        }
    }

    private fun pollAndSendOnce() {
        if (!prefs.isPaired()) {
            return
        }
        val messages = ApiClient.pollDueMessages(prefs.serverUrl, prefs.deviceToken)
        for (msg in messages) {
            val sendResult = SmsSender.send(this, msg.phone, msg.body)
            if (sendResult.isSuccess) {
                ApiClient.acknowledge(prefs.serverUrl, prefs.deviceToken, msg.id, "sent")
                broadcastLog("Sent SMS #${msg.id} to ${msg.phone}")
            } else {
                val err = sendResult.exceptionOrNull()?.message ?: "Unknown SMS error"
                ApiClient.acknowledge(prefs.serverUrl, prefs.deviceToken, msg.id, "failed", err)
                broadcastLog("Failed SMS #${msg.id} to ${msg.phone}: $err")
            }
        }
    }

    private fun broadcastLog(message: String) {
        val intent = Intent(ACTION_LOG).apply {
            setPackage(packageName)
            putExtra(EXTRA_LOG_MESSAGE, message)
        }
        sendBroadcast(intent)
    }

    override fun onDestroy() {
        scheduler?.shutdownNow()
        scheduler = null
        super.onDestroy()
    }

    override fun onBind(intent: Intent?): IBinder? = null

    private fun createNotificationChannel() {
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O) {
            val channel = NotificationChannel(
                CHANNEL_ID,
                "iRemind SMS Relay",
                NotificationManager.IMPORTANCE_LOW
            ).apply {
                description = "Keeps iRemind connected to send scheduled Google Calendar SMS reminders."
            }
            val nm = getSystemService(NotificationManager::class.java)
            nm.createNotificationChannel(channel)
        }
    }

    private fun buildNotification(text: String): Notification {
        val openApp = PendingIntent.getActivity(
            this,
            0,
            Intent(this, MainActivity::class.java),
            PendingIntent.FLAG_IMMUTABLE
        )
        return NotificationCompat.Builder(this, CHANNEL_ID)
            .setContentTitle("iRemind SMS Bridge")
            .setContentText(text)
            .setSmallIcon(android.R.drawable.ic_dialog_email)
            .setContentIntent(openApp)
            .setOngoing(true)
            .build()
    }

    companion object {
        const val CHANNEL_ID = "iremind_relay_channel"
        const val NOTIFICATION_ID = 1001
        const val ACTION_LOG = "com.iremind.companion.ACTION_LOG"
        const val EXTRA_LOG_MESSAGE = "log_message"
    }
}
