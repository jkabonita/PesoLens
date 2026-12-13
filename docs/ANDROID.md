# PesoLens Android

The Kotlin app in apps/android connects to the production PesoLens HTTPS application. It includes every web section, interactive crypto graphs, calculators, source links, reload, back navigation, connection errors and optional region location. Data updates reach the app whenever the saved web application refreshes. No crawler credentials are present in the APK.

The Kotlin client uses a WebView and requires a connection to load financial data. Sections > About PesoLens shows a native dialog with Jancee Kenn Abonita’s developer credit and embedded portrait even when the website is unavailable. External publisher links open in the device browser. The embedded browser accepts only the PesoLens HTTPS origin, blocks mixed content and file access, cancels certificate errors and exposes no JavaScript bridge. Location needs an explicit in-app choice and Android permission; manual region selection remains available.

## Build

Install JDK 17, Android SDK platform 35 and build tools 35.0.0. Set ANDROID_HOME to the SDK directory. The wrapper selects Gradle 8.11.1. Run the build from apps/android on Windows.

~~~powershell
.\gradlew.bat --no-daemon :app:assembleDebug :app:lintDebug
~~~

The installable test APK is app/build/outputs/apk/debug/app-debug.apk. The Actions Android workflow builds and uploads it for relevant pull requests, main changes and manual runs. Android 8.0/API 26 or newer is required.

For a signed distribution build, provide PESOLENS_KEYSTORE_PATH and PESOLENS_KEYSTORE_PASSWORD and use alias pesolens. Set PESOLENS_VERSION_CODE above any installed build. Run the following commands with the signing environment set.

~~~powershell
.\gradlew.bat --no-daemon :app:assembleRelease :app:lintRelease
& "$env:ANDROID_HOME/build-tools/35.0.0/apksigner.bat" verify --verbose app/build/outputs/apk/release/app-release.apk
Get-FileHash app/build/outputs/apk/release/app-release.apk -Algorithm SHA256
~~~

Keep the signing identity for future upgrades; changing it prevents in-place updates. The private keystore and local.properties are ignored by Git.

Actions reads ANDROID_KEYSTORE_BASE64 and ANDROID_KEYSTORE_PASSWORD from encrypted repository secrets to build a signed release artifact on main. It never signs untrusted pull-request code with the distribution key. Builds without those secrets still produce the clearly labelled debug artifact.

For a signed main build, the publish job attaches PesoLens.apk and SHA256SUMS.txt to a GitHub Release named for the run. Debug artifacts expire after 30 days and signed workflow artifacts after 90 days. To verify a download, compare its SHA-256 hash with SHA256SUMS.txt. App updates require installation of the newer signed APK. Financial data updates appear when the app loads the website.
