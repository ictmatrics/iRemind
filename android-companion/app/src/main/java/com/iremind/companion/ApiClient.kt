package com.iremind.companion

import org.json.JSONArray
import org.json.JSONObject
import java.io.BufferedReader
import java.io.InputStreamReader
import java.io.OutputStreamWriter
import java.net.HttpURLConnection
import java.net.URL

data class QueuedSms(
    val id: Long,
    val phone: String,
    val body: String
)

data class PairResult(
    val ok: Boolean,
    val deviceToken: String = "",
    val businessName: String = "",
    val pollIntervalSeconds: Int = 30,
    val error: String = ""
)

object ApiClient {

    fun pair(serverUrl: String, pairingCode: String, deviceName: String): PairResult {
        val payload = JSONObject().apply {
            put("pairing_code", pairingCode.trim().uppercase())
            put("device_name", deviceName)
        }
        val (code, json) = request("POST", "${serverUrl.trimEnd('/')}/api/device/pair", null, payload)
        if (code in 200..299 && json.optBoolean("ok", false)) {
            return PairResult(
                ok = true,
                deviceToken = json.optString("device_token", ""),
                businessName = json.optString("business_name", "iRemind"),
                pollIntervalSeconds = json.optInt("poll_interval_seconds", 30)
            )
        }
        return PairResult(
            ok = false,
            error = json.optString("error", "Pairing failed (HTTP $code)")
        )
    }

    fun pollDueMessages(serverUrl: String, deviceToken: String): List<QueuedSms> {
        val (code, json) = request("GET", "${serverUrl.trimEnd('/')}/api/device/poll", deviceToken, null)
        if (code !in 200..299 || !json.optBoolean("ok", false)) {
            return emptyList()
        }
        val arr: JSONArray = json.optJSONArray("messages") ?: return emptyList()
        val list = mutableListOf<QueuedSms>()
        for (i in 0 until arr.length()) {
            val item = arr.optJSONObject(i) ?: continue
            val id = item.optLong("id", 0L)
            val phone = item.optString("recipient_phone", "")
            val body = item.optString("message_body", "")
            if (id > 0L && phone.isNotBlank() && body.isNotBlank()) {
                list.add(QueuedSms(id = id, phone = phone, body = body))
            }
        }
        return list
    }

    fun acknowledge(serverUrl: String, deviceToken: String, reminderId: Long, status: String, error: String? = null): Boolean {
        val payload = JSONObject().apply {
            put("reminder_id", reminderId)
            put("status", status)
            if (!error.isNullOrBlank()) {
                put("error", error)
            }
        }
        val (code, json) = request("POST", "${serverUrl.trimEnd('/')}/api/device/ack", deviceToken, payload)
        return code in 200..299 && json.optBoolean("ok", false)
    }

    private fun request(method: String, fullUrl: String, bearerToken: String?, body: JSONObject?): Pair<Int, JSONObject> {
        var conn: HttpURLConnection? = null
        return try {
            conn = (URL(fullUrl).openConnection() as HttpURLConnection).apply {
                requestMethod = method
                connectTimeout = 15_000
                readTimeout = 15_000
                setRequestProperty("Accept", "application/json")
                if (!bearerToken.isNullOrBlank()) {
                    setRequestProperty("Authorization", "Bearer $bearerToken")
                }
                if (body != null) {
                    doOutput = true
                    setRequestProperty("Content-Type", "application/json; charset=utf-8")
                    OutputStreamWriter(outputStream, Charsets.UTF_8).use { writer ->
                        writer.write(body.toString())
                    }
                }
            }

            val code = conn.responseCode
            val stream = if (code in 200..299) conn.inputStream else conn.errorStream
            val text = if (stream != null) {
                BufferedReader(InputStreamReader(stream, Charsets.UTF_8)).use { it.readText() }
            } else {
                ""
            }
            val parsed = try {
                if (text.isNotBlank()) JSONObject(text) else JSONObject()
            } catch (_: Exception) {
                JSONObject().put("error", "Invalid JSON from server")
            }
            code to parsed
        } catch (e: Exception) {
            0 to JSONObject().put("error", e.message ?: "Network error")
        } finally {
            conn?.disconnect()
        }
    }
}
