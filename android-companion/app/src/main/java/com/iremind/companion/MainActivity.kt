package com.iremind.companion

import android.Manifest
import android.content.BroadcastReceiver
import android.content.Context
import android.content.Intent
import android.content.IntentFilter
import android.content.pm.PackageManager
import android.os.Build
import android.os.Bundle
import android.widget.Button
import android.widget.EditText
import android.widget.TextView
import android.widget.Toast
import androidx.appcompat.app.AppCompatActivity
import androidx.core.app.ActivityCompat
import androidx.core.content.ContextCompat
import java.text.SimpleDateFormat
import java.util.Date
import java.util.Locale
import java.util.concurrent.Executors

class MainActivity : AppCompatActivity() {

    private lateinit var prefs: Prefs
    private lateinit var serverUrlInput: EditText
    private lateinit var pairingCodeInput: EditText
    private lateinit var statusText: TextView
    private lateinit var logText: TextView
    private lateinit var pairBtn: Button
    private lateinit var toggleRelayBtn: Button
    private val ioExecutor = Executors.newSingleThreadExecutor()

    private val logReceiver = object : BroadcastReceiver() {
        override fun onReceive(context: Context?, intent: Intent?) {
            val msg = intent?.getStringExtra(SmsRelayService.EXTRA_LOG_MESSAGE) ?: return
            appendLog(msg)
        }
    }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        setContentView(R.layout.activity_main)

        prefs = Prefs(this)
        serverUrlInput = findViewById(R.id.inputServerUrl)
        pairingCodeInput = findViewById(R.id.inputPairingCode)
        statusText = findViewById(R.id.textStatus)
        logText = findViewById(R.id.textLog)
        pairBtn = findViewById(R.id.btnPair)
        toggleRelayBtn = findViewById(R.id.btnToggleRelay)

        serverUrlInput.setText(prefs.serverUrl)
        refreshUi()

        pairBtn.setOnClickListener { handlePairClick() }
        toggleRelayBtn.setOnClickListener { handleToggleRelay() }

        requestNeededPermissions()
    }

    override fun onStart() {
        super.onStart()
        val filter = IntentFilter(SmsRelayService.ACTION_LOG)
        ContextCompat.registerReceiver(this, logReceiver, filter, ContextCompat.RECEIVER_NOT_EXPORTED)
    }

    override fun onStop() {
        unregisterReceiver(logReceiver)
        super.onStop()
    }

    private fun handlePairClick() {
        val url = serverUrlInput.text.toString().trim()
        val code = pairingCodeInput.text.toString().trim()
        if (url.isBlank() || code.isBlank()) {
            Toast.makeText(this, "Enter both Backend URL and Pairing Code.", Toast.LENGTH_SHORT).show()
            return
        }

        pairBtn.isEnabled = false
        appendLog("Pairing with $url ...")

        ioExecutor.execute {
            val deviceName = "${Build.MANUFACTURER} ${Build.MODEL}".trim()
            val result = ApiClient.pair(url, code, deviceName)
            runOnUiThread {
                pairBtn.isEnabled = true
                if (result.ok) {
                    prefs.serverUrl = url
                    prefs.deviceToken = result.deviceToken
                    prefs.businessName = result.businessName
                    prefs.pollIntervalSeconds = result.pollIntervalSeconds
                    pairingCodeInput.setText("")
                    appendLog("Paired successfully with ${result.businessName}!")
                    startRelayService()
                } else {
                    appendLog("Pairing failed: ${result.error}")
                    Toast.makeText(this, result.error, Toast.LENGTH_LONG).show()
                }
                refreshUi()
            }
        }
    }

    private fun handleToggleRelay() {
        if (!prefs.isPaired()) {
            Toast.makeText(this, "Pair your phone first.", Toast.LENGTH_SHORT).show()
            return
        }
        if (prefs.relayEnabled) {
            prefs.relayEnabled = false
            stopService(Intent(this, SmsRelayService::class.java))
            appendLog("SMS Relay paused.")
        } else {
            if (!hasSmsPermission()) {
                requestNeededPermissions()
                return
            }
            startRelayService()
        }
        refreshUi()
    }

    private fun startRelayService() {
        if (!hasSmsPermission()) {
            requestNeededPermissions()
            return
        }
        prefs.relayEnabled = true
        ContextCompat.startForegroundService(this, Intent(this, SmsRelayService::class.java))
        appendLog("SMS Relay started (polling every ${prefs.pollIntervalSeconds}s).")
        refreshUi()
    }

    private fun refreshUi() {
        if (!prefs.isPaired()) {
            statusText.text = "Status: Not Paired"
            toggleRelayBtn.text = "Start SMS Relay"
            toggleRelayBtn.isEnabled = false
        } else {
            val state = if (prefs.relayEnabled) "ACTIVE" else "PAUSED"
            statusText.text = "Status: $state • ${prefs.businessName}"
            toggleRelayBtn.text = if (prefs.relayEnabled) "Pause SMS Relay" else "Start SMS Relay"
            toggleRelayBtn.isEnabled = true
        }
    }

    private fun appendLog(line: String) {
        val ts = SimpleDateFormat("HH:mm:ss", Locale.US).format(Date())
        logText.text = "[$ts] $line\n${logText.text}".take(4000)
    }

    private fun hasSmsPermission(): Boolean {
        return ContextCompat.checkSelfPermission(this, Manifest.permission.SEND_SMS) ==
            PackageManager.PERMISSION_GRANTED
    }

    private fun requestNeededPermissions() {
        val needed = mutableListOf<String>()
        if (!hasSmsPermission()) {
            needed.add(Manifest.permission.SEND_SMS)
        }
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU) {
            if (ContextCompat.checkSelfPermission(this, Manifest.permission.POST_NOTIFICATIONS) !=
                PackageManager.PERMISSION_GRANTED
            ) {
                needed.add(Manifest.permission.POST_NOTIFICATIONS)
            }
        }
        if (needed.isNotEmpty()) {
            ActivityCompat.requestPermissions(this, needed.toTypedArray(), 101)
        }
    }
}
