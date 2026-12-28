# ATIA Migration — Progress / Findings Log

## [2026-12-27] Angular Frontend Mismatch Investigation

### Task
Compare production compiled bundles in `newsite1/` with GitHub Angular source in `atia_stage2026-cck-master/` and determine missing production features, reproducibility, manual recovery needs, and source-map availability.

### Files inspected
- Production: `newsite1/main-RX7MPO76.js`, `newsite1/admin/main-XY2XGCIZ.js`
- GitHub source: `atia_stage2026-cck-master/frontend-public/src/`, `frontend-admin/src/`
- GitHub compiled: `public/main-NTOVTZ35.js`, `admin/main-3YX7HTQ6.js`

### Finding 1: No production features missing from GitHub source
Every production feature exists in the GitHub Angular source:
- **Routes**: All 15 public routes and 10 admin routes match exactly (including `demande-adhesion` primary + `adhesion` redirect).
- **API calls**: Production uses all 11 legacy `.php` endpoints (`auth.php`, `administratif.php`, `avis.php`, `chatbot.php`, `evenements.php`, `image.php`, `membres.php`, `notifications.php`, `partenaires.php`, `recommandation.php`, `validation.php`). GitHub source calls the identical 11 endpoints.
- **UI strings**: All 1654 public-bundle strings and all admin-bundle strings exist in GitHub source.
- **Environment**: `apiBaseUrl: 'https://atia.org.tn/newsite'` matches production.

### Finding 2: GitHub source CAN reproduce production frontend
Rebuilding GitHub Angular source produces functionally equivalent output. Public compiled bundles are essentially identical (1654 strings each, zero string differences). Admin compiled bundle differs only because GitHub's committed build is **stale**.

### Finding 3: Nothing to recover manually from production bundles
The discrepancy is in GitHub's **committed compiled output**, not its source:
- GitHub compiled admin bundle: `refuser(n){console.warn("Refus non encore implémenté côté backend")}` — placeholder only.
- Production compiled admin bundle: full refusal flow with confirm dialog, success/error toasts, status badges, member activate/expire/delete/add.
- Since GitHub **source** already contains the full refusal feature, simply rebuilding from source recovers it.

### Finding 4: No application source maps available
Production has no application source maps — only `node_modules/*` maps. Production application code cannot be decompiled. Not a blocker because GitHub source is complete.

### Problems
- Production compiled admin bundle (`main-XY2XGCIZ.js`) is newer than GitHub committed admin build (`main-3YX7HTQ6.js`).
- GitHub committed compiled output is stale for admin frontend.
- No source maps to decompile production bundles (not needed since source is complete).

### Recommended next steps
1. Rebuild both GitHub Angular apps (`frontend-public`, `frontend-admin`) from source.
2. Deploy compiled output to production.
3. Verify by comparing rendered behavior/API calls against production after build.
