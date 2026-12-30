# iLearn Bridge (`/reader`)

Local-first read-only bridge & web reader connecting **Zwanane** (`Notak`, `Ulwazi`, `Timio`, `Qprint`, `mReceipt`) to the **Mphatic.Local System Gateway** and companion Android clients over LAN.

## Components
- `bridge_core.php` — Unified SQLite read-only aggregator for notes, course docs, Timio schedules, Qprint business dossiers, and virtual Markdown views.
- `api.php` & `mobile_api.php` — JSON REST endpoints for desktop web reader, Cannai mRead, and Flutter mobile clients.
- `index.php` & `assets/marked.min.js` — Clean web reading studio with Markdown rendering.
- `wakina_sync.php` & `udp_beacon.py` — LAN auto-discovery beacon and Wakina sync endpoint.
- `download_apk.php` — Local LAN APK distribution endpoint.

---

*Built by **Mphathisi Ndlovu** (`Teqmaster` / `Mphatic`) under **M.P.A.S** · [mphathisi.com](https://mphathisi.com) · [iDevMight29K](https://idevmight29k.vercel.app) · [@theteqmaster-cyber](https://github.com/theteqmaster-cyber)*
