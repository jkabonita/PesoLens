package ph.pesolens.app

import android.Manifest
import android.annotation.SuppressLint
import android.app.Activity
import android.app.AlertDialog
import android.content.Intent
import android.content.pm.PackageManager
import android.graphics.Color
import android.net.Uri
import android.net.http.SslError
import android.os.Bundle
import android.view.View
import android.webkit.*
import android.widget.*

class MainActivity : Activity() {
    private val home = "https://pesolens-neon-render.onrender.com"
    private val host = "pesolens-neon-render.onrender.com"
    private lateinit var web: WebView
    private lateinit var progress: ProgressBar
    private lateinit var status: TextView
    private var locationCallback: GeolocationPermissions.Callback? = null
    private var locationOrigin: String? = null

    @SuppressLint("SetJavaScriptEnabled")
    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        val root = LinearLayout(this).apply { orientation = LinearLayout.VERTICAL; setBackgroundColor(Color.WHITE) }
        if (android.os.Build.VERSION.SDK_INT >= 30) {
            root.setOnApplyWindowInsetsListener { v, insets ->
                val bars = insets.getInsets(android.view.WindowInsets.Type.systemBars())
                v.setPadding(bars.left, bars.top, bars.right, bars.bottom); insets
            }
        }
        val bar = LinearLayout(this).apply { setBackgroundColor(Color.rgb(21, 62, 53)); gravity = android.view.Gravity.CENTER_VERTICAL }
        val title = TextView(this).apply { setText(R.string.app_name); textSize = 21f; setTextColor(Color.WHITE); setPadding(20, 12, 8, 12) }
        bar.addView(title, LinearLayout.LayoutParams(0, (56 * resources.displayMetrics.density).toInt(), 1f))
        fun action(label: String, run: () -> Unit) {
            bar.addView(Button(this).apply { text = label; contentDescription = label; setOnClickListener { run() } })
        }
        action("Sections") { sections() }; action("Reload") { web.reload() }
        root.addView(bar)
        progress = ProgressBar(this, null, android.R.attr.progressBarStyleHorizontal)
        root.addView(progress, LinearLayout.LayoutParams(-1, 4))
        status = TextView(this).apply { visibility = View.GONE; setPadding(20, 16, 20, 16); setTextColor(Color.rgb(21, 62, 53)); setOnClickListener { web.reload() } }
        root.addView(status)
        web = WebView(this)
        root.addView(web, LinearLayout.LayoutParams(-1, 0, 1f)); setContentView(root)
        with(web.settings) {
            javaScriptEnabled = true; domStorageEnabled = true
            allowFileAccess = false; allowContentAccess = false
            mixedContentMode = WebSettings.MIXED_CONTENT_NEVER_ALLOW
            setSupportMultipleWindows(false); javaScriptCanOpenWindowsAutomatically = false
            userAgentString += " PesoLensAndroid/1.0"
        }
        CookieManager.getInstance().setAcceptThirdPartyCookies(web, false)
        web.webViewClient = object : WebViewClient() {
            override fun shouldOverrideUrlLoading(view: WebView, request: WebResourceRequest): Boolean = route(request.url)
            override fun onPageFinished(view: WebView, url: String) { progress.visibility = View.GONE }
            override fun onReceivedError(view: WebView, request: WebResourceRequest, error: WebResourceError) {
                if (request.isForMainFrame) showError("Connection unavailable. Check your network and tap here to retry.")
            }
            override fun onReceivedHttpError(view: WebView, request: WebResourceRequest, response: WebResourceResponse) {
                if (request.isForMainFrame && response.statusCode >= 400) showError("The service returned HTTP " + response.statusCode + ". Tap here to retry.")
            }
            override fun onReceivedSslError(view: WebView, handler: SslErrorHandler, error: SslError) {
                handler.cancel(); showError("The secure connection could not be verified. Tap here to retry.")
            }
            override fun onPageStarted(view: WebView, url: String, favicon: android.graphics.Bitmap?) { status.visibility = View.GONE; progress.visibility = View.VISIBLE }
        }
        web.webChromeClient = object : WebChromeClient() {
            override fun onProgressChanged(view: WebView, value: Int) { progress.progress = value }
            override fun onGeolocationPermissionsShowPrompt(origin: String, callback: GeolocationPermissions.Callback) {
                if (!internal(Uri.parse(origin))) { callback.invoke(origin, false, false); return }
                AlertDialog.Builder(this@MainActivity).setTitle("Use your location?").setMessage("PesoLens can suggest your Philippine region. You can also choose a region manually.")
                    .setNegativeButton("Choose manually") { _, _ -> callback.invoke(origin, false, false) }
                    .setPositiveButton("Allow once") { _, _ ->
                        if (checkSelfPermission(Manifest.permission.ACCESS_COARSE_LOCATION) == PackageManager.PERMISSION_GRANTED) callback.invoke(origin, true, false)
                        else { locationOrigin = origin; locationCallback = callback; requestPermissions(arrayOf(Manifest.permission.ACCESS_COARSE_LOCATION, Manifest.permission.ACCESS_FINE_LOCATION), 10) }
                    }.setOnCancelListener { callback.invoke(origin, false, false) }.show()
            }
            override fun onPermissionRequest(request: PermissionRequest) { request.deny() }
        }
        web.setDownloadListener { url, _, _, _, _ -> if (internal(Uri.parse(url))) external(Uri.parse(url)) }
        if (savedInstanceState == null) web.loadUrl(home) else web.restoreState(savedInstanceState)
    }
    private fun internal(uri: Uri): Boolean = uri.scheme == "https" && uri.host == host && (uri.port == -1 || uri.port == 443) && uri.userInfo == null
    private fun route(uri: Uri): Boolean {
        if (internal(uri)) return false
        if (uri.scheme in listOf("https", "mailto", "tel")) external(uri)
        return true
    }
    private fun external(uri: Uri) {
        try { startActivity(Intent(Intent.ACTION_VIEW, uri).addCategory(Intent.CATEGORY_BROWSABLE)) }
        catch (_: android.content.ActivityNotFoundException) { Toast.makeText(this, "No app can open this link.", Toast.LENGTH_SHORT).show() }
    }
    private fun showError(message: String) { status.text = message; status.visibility = View.VISIBLE; progress.visibility = View.GONE }
    private fun sections() {
        val paths = arrayOf("", "wages", "economy", "exchange", "budgets", "banks", "fuel", "news", "crypto", "taxes", "location", "sources")
        val names = arrayOf("Overview", "Wages and living", "Economy", "Exchange rates", "Public budgets", "Banks and wallets", "Fuel watch", "Money headlines", "Crypto", "Take-home pay", "Your region", "Sources and freshness")
        AlertDialog.Builder(this).setTitle("Explore PesoLens").setItems(names + getString(R.string.about_title)) { _, index ->
            if (index == paths.size) showAbout() else web.loadUrl(home + "/" + paths[index])
        }.show()
    }
    private fun showAbout() {
        val dp = resources.displayMetrics.density
        val space = (20 * dp).toInt()
        val portraitSize = (132 * dp).toInt()
        val content = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            gravity = android.view.Gravity.CENTER_HORIZONTAL
            setPadding(space, space, space, 0)
        }
        content.addView(ImageView(this).apply {
            setImageResource(R.drawable.developer)
            contentDescription = getString(R.string.developer)
        }, portraitSize, portraitSize)
        fun label(id: Int, size: Float, top: Int) {
            content.addView(TextView(this).apply {
                setText(id)
                textSize = size
                setTextColor(Color.rgb(24, 61, 52))
                gravity = android.view.Gravity.CENTER
                setPadding(0, top, 0, 0)
            })
        }
        label(R.string.developer, 21f, space)
        label(R.string.developer_role, 15f, 0)
        label(R.string.about_description, 15f, space)
        AlertDialog.Builder(this).setTitle(R.string.about_title)
            .setView(ScrollView(this).apply { addView(content) })
            .setPositiveButton(android.R.string.ok, null).show()
    }
    override fun onRequestPermissionsResult(requestCode: Int, permissions: Array<out String>, grantResults: IntArray) {
        super.onRequestPermissionsResult(requestCode, permissions, grantResults)
        if (requestCode == 10) { locationCallback?.invoke(locationOrigin, grantResults.any { it == PackageManager.PERMISSION_GRANTED }, false); locationCallback = null; locationOrigin = null }
    }
    override fun onSaveInstanceState(outState: Bundle) { super.onSaveInstanceState(outState); web.saveState(outState) }
    @Deprecated("Platform back navigation")
    override fun onBackPressed() { if (web.canGoBack()) web.goBack() else super.onBackPressed() }
    override fun onDestroy() { locationCallback?.invoke(locationOrigin, false, false); web.destroy(); super.onDestroy() }
}
