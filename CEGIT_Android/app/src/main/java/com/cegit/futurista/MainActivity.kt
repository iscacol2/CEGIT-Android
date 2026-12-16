package com.cegit.futurista

import android.annotation.SuppressLint
import android.app.Activity
import android.print.PrintManager
import android.content.Context
import android.os.Bundle
import android.os.StrictMode
import android.webkit.JavascriptInterface
import android.webkit.WebChromeClient
import android.webkit.JsPromptResult
import android.webkit.JsResult
import android.app.AlertDialog
import android.widget.EditText
import android.webkit.WebView
import android.webkit.ValueCallback
import android.content.Intent
import android.net.Uri
import android.webkit.WebViewClient
import org.json.JSONObject
import java.net.HttpURLConnection
import java.net.URL

class MainActivity : Activity() {
    private lateinit var web: WebView
    private lateinit var db: Database
    private var fileCallback: ValueCallback<Array<Uri>>? = null
    private val fileRequest = 101
    @SuppressLint("SetJavaScriptEnabled")
    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        db = Database(this)
        StrictMode.setThreadPolicy(StrictMode.ThreadPolicy.Builder().permitAll().build())
        web = WebView(this)
        web.settings.javaScriptEnabled = true
        web.settings.domStorageEnabled = true
        web.settings.allowFileAccess = true
        web.settings.allowContentAccess = true
        web.settings.setSupportZoom(false)
        web.webViewClient = WebViewClient()
        web.webChromeClient = object : WebChromeClient() {
            override fun onJsAlert(view: WebView?, url: String?, message: String?, result: JsResult?): Boolean {
                AlertDialog.Builder(this@MainActivity).setMessage(message ?: "").setPositiveButton("Aceptar") { _, _ -> result?.confirm() }.setOnCancelListener { result?.cancel() }.show(); return true
            }
            override fun onJsConfirm(view: WebView?, url: String?, message: String?, result: JsResult?): Boolean {
                AlertDialog.Builder(this@MainActivity).setMessage(message ?: "").setPositiveButton("Aceptar") { _, _ -> result?.confirm() }.setNegativeButton("Cancelar") { _, _ -> result?.cancel() }.setOnCancelListener { result?.cancel() }.show(); return true
            }
            override fun onJsPrompt(view: WebView?, url: String?, message: String?, defaultValue: String?, result: JsPromptResult?): Boolean {
                val input = EditText(this@MainActivity).apply { setText(defaultValue ?: "") }
                AlertDialog.Builder(this@MainActivity).setTitle(message ?: "").setView(input).setPositiveButton("Aceptar") { _, _ -> result?.confirm(input.text.toString()) }.setNegativeButton("Cancelar") { _, _ -> result?.cancel() }.setOnCancelListener { result?.cancel() }.show(); return true
            }
            override fun onShowFileChooser(view: WebView?, callback: ValueCallback<Array<Uri>>?, params: FileChooserParams?): Boolean {
                fileCallback?.onReceiveValue(null)
                fileCallback = callback
                val intent = Intent(Intent.ACTION_GET_CONTENT).apply { addCategory(Intent.CATEGORY_OPENABLE); type = "application/json" }
                return try { startActivityForResult(Intent.createChooser(intent, "Seleccionar respaldo CEGIT"), fileRequest); true } catch (_: Exception) { fileCallback = null; false }
            }
        }
        web.addJavascriptInterface(Bridge(), "CEGIT")
        setContentView(web)
        web.loadUrl("file:///android_asset/index.html")
    }
    @Deprecated("Deprecated in Android API")
    override fun onActivityResult(requestCode: Int, resultCode: Int, data: Intent?) {
        super.onActivityResult(requestCode, resultCode, data)
        if (requestCode == fileRequest) {
            val result = if (resultCode == RESULT_OK && data?.data != null) arrayOf(data.data!!) else null
            fileCallback?.onReceiveValue(result); fileCallback = null
        }
    }
    override fun onBackPressed() {
        web.evaluateJavascript("if(window.goBackView){goBackView()} else {false}") { result -> if (result == "false") super.onBackPressed() }
    }

    inner class Bridge {
        @JavascriptInterface fun init(): String = JSONObject().apply {
            put("config", db.rows("configuracion_sistema").optJSONObject(0) ?: JSONObject())
            put("accounts", db.rows("cuentas")); put("categories", db.rows("categorias")); put("people", db.rows("personas")); put("movements", db.rows("movimientos")); put("users", db.rows("usuarios"))
        }.toString()
        @JavascriptInterface fun login(user: String, pass: String): Boolean = db.login(user, pass)
        @JavascriptInterface fun save(table: String, json: String): String = try { JSONObject().put("id", db.save(table, JSONObject(json))).toString().also { db.persistAutoBackup(this@MainActivity) } } catch (e: Exception) { JSONObject().put("error", e.message ?: "No se pudo guardar").toString() }
        @JavascriptInterface fun delete(table: String, id: Long): Boolean = try { (db.delete(table, id) > 0).also { if (it) db.persistAutoBackup(this@MainActivity) } } catch (_: Exception) { false }
        @JavascriptInterface fun config(json: String): Boolean = try { db.updateConfig(JSONObject(json)).also { if (it) db.persistAutoBackup(this@MainActivity) } } catch (_: Exception) { false }
        @JavascriptInterface fun changePassword(user: String, old: String, next: String): Boolean = db.changePassword(user, old, next).also { if (it) db.persistAutoBackup(this@MainActivity) }
        @JavascriptInterface fun addUser(user: String, name: String, pass: String): Boolean = db.addUser(user, name, pass).also { if (it) db.persistAutoBackup(this@MainActivity) }
        @JavascriptInterface fun backup(): String = db.backup().toString()
        @JavascriptInterface fun restore(json: String): Boolean = try { db.restore(JSONObject(json)).also { if (it) db.persistAutoBackup(this@MainActivity) } } catch (_: Exception) { false }
        @JavascriptInterface fun printPage() { runOnUiThread { try { val pm = getSystemService(Context.PRINT_SERVICE) as PrintManager; pm.print("CEGIT Futurista", web.createPrintDocumentAdapter("CEGIT Futurista"), null) } catch (_: Exception) {} } }
        @JavascriptInterface fun fetchBcv(): String {
            return try {
                val c = URL("https://www.bcv.org.ve/").openConnection() as HttpURLConnection
                c.connectTimeout = 7000; c.readTimeout = 7000; c.setRequestProperty("User-Agent", "Mozilla/5.0"); c.requestMethod = "GET"
                val html = c.inputStream.bufferedReader(Charsets.UTF_8).use { it.readText() }; c.disconnect()
                val text = html.replace(Regex("<script[^>]*>.*?</script>", setOf(RegexOption.IGNORE_CASE, RegexOption.DOT_MATCHES_ALL)), " ").replace(Regex("<[^>]+>"), " ")
                val m = Regex("USD\\s{0,200}([0-9]{1,5}[,.][0-9]{2,4})", RegexOption.IGNORE_CASE).find(text)
                m?.groupValues?.get(1)?.replace(',', '.') ?: ""
            } catch (_: Exception) { "" }
        }
    }
}
