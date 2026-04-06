# Laravel Backend API — Shift Load Dump

## Latar Belakang

Aplikasi backend yang ada (`C:\herfan-data\research\oauth\apps\shift-load-dump\backend`) adalah aplikasi **Node.js/Express** sederhana dengan:
- **1 endpoint** GET `/shiftloaddump` yang diproteksi dengan JWT Keycloak
- **Database**: Microsoft SQL Server (mssql)
- **Auth**: Keycloak JWKS (RS256) via `express-jwt` + `jwks-rsa`
- **Filter**: query parameter `startDate` dan `endDate`

Tujuannya adalah mereplikasi aplikasi tersebut secara fungsional identik menggunakan **Laravel** (PHP) di direktori `C:\herfan-data\research\oauth\apps\shift-load-dump\backend-laravel02`.

---

## Perbandingan Fitur: Node.js vs Laravel

| Fitur | Node.js (asal) | Laravel (target) |
|---|---|---|
| Framework | Express 5 | Laravel 11+ |
| Auth | express-jwt + jwks-rsa | Custom middleware JWKS |
| Database | mssql (SQL Server) | Eloquent + sqlsrv driver |
| Endpoint | `GET /shiftloaddump` | `GET /api/shiftloaddump` |
| Filter | `?startDate=&endDate=` | sama |
| CORS | cors package | Laravel CORS config |
| Config | dotenv `.env` | Laravel `.env` |

---

## User Review Required

> [!IMPORTANT]
> Laravel menggunakan prefix `/api` secara default untuk routes API. Endpoint akan menjadi `GET /api/shiftloaddump`. Jika frontend menggunakan `/shiftloaddump` (tanpa prefix), perlu diinformasikan agar disesuaikan — **atau** prefix bisa dihilangkan.

> [!WARNING]
> PHP memerlukan ekstensi **`sqlsrv`** dan **`pdo_sqlsrv`** yang harus diinstall terpisah (Microsoft ODBC Driver for SQL Server). Pastikan environment target (server/lokal) sudah memilikinya.

> [!NOTE]
> Validasi JWT Keycloak akan diimplementasi via **custom middleware** yang mem-fetch JWKS dari Keycloak URL dan memverifikasi token RS256 secara manual — karena Laravel tidak punya package resmi setara `express-jwt` + `jwks-rsa`.

---

## Proposed Changes

### Struktur Direktori Target

```
backend-laravel/
├── app/
│   ├── Http/
│   │   ├── Controllers/
│   │   │   └── ShiftLoadDumpController.php   [NEW]
│   │   └── Middleware/
│   │       └── KeycloakJwtMiddleware.php     [NEW]
├── config/
│   └── cors.php                              [MODIFY]
├── routes/
│   └── api.php                               [MODIFY]
├── .env                                      [NEW]
├── .env.example                              [NEW]
└── ... (file Laravel standar lainnya)
```

---

### Komponen 1: Setup Project Laravel

#### [NEW] Instalasi Laravel

Buat project Laravel baru di direktori `backend-laravel02/` menggunakan Composer:

```bash
composer create-project laravel/laravel . --prefer-dist
```

Dependencies yang akan ditambahkan:
- `firebase/php-jwt` — untuk decode & verify JWT RS256
- `guzzlehttp/guzzle` — untuk fetch JWKS dari Keycloak (sudah include di Laravel)

---

### Komponen 2: Environment Configuration

#### [NEW] `.env`
Replikasi variabel environment dari Node.js ke format Laravel:

```env
APP_NAME=ShiftLoadDump
APP_ENV=local
APP_PORT=3000

DB_CONNECTION=sqlsrv
DB_HOST=203.80.13.234\SQL2019
DB_PORT=1433
DB_DATABASE=SNCMineLink_DH_New
DB_USERNAME=kalvari
DB_PASSWORD=Satnetcom!12

KEYCLOAK_URL=https://keycloak.satnetcom.my.id
KEYCLOAK_REALM=snc-test
KEYCLOAK_CLIENT_ID=minedispatch-web
```

#### [NEW] `.env.example`
Versi kosong dari `.env` untuk dokumentasi.

---

### Komponen 3: Middleware JWT Keycloak

#### [NEW] `app/Http/Middleware/KeycloakJwtMiddleware.php`

Middleware ini mereplikasi logika `checkJwt` dari Node.js:

1. **Ambil token** dari header `Authorization: Bearer <token>`
2. **Fetch JWKS** dari `KEYCLOAK_URL/realms/KEYCLOAK_REALM/protocol/openid-connect/certs`
3. **Verifikasi JWT** dengan RS256 menggunakan public key dari JWKS
4. **Validasi issuer** sama persis dengan Node.js (`issuer: KEYCLOAK_URL/realms/KEYCLOAK_REALM`)
5. **Cache JWKS** untuk efisiensi (menggunakan Laravel Cache)
6. Jika gagal: return `401 Unauthorized`

Menggunakan library `firebase/php-jwt` untuk decode RS256.

---

### Komponen 4: Controller

#### [NEW] `app/Http/Controllers/ShiftLoadDumpController.php`

Mereplikasi logika endpoint `GET /shiftloaddump`:

```php
// Query SQL identik dengan Node.js
SELECT TOP 20 
    tsd.dtTimeFull,
    eqT.strName as Truck,
    eqS.strName as Shovel,
    flMaterialTonnage as MaterialTonnage,
    flMaterialVolume as MaterialVolume
FROM tabShiftLoads_dump tsd
LEFT JOIN tabEquipment eqT ON tsd.TruckID = eqT.EquipmentID
LEFT JOIN tabEquipment eqS ON tsd.ShovelID = eqS.EquipmentID
WHERE 1=1
[AND dtTimeFull >= :startDate]   -- jika ada query param
[AND dtTimeFull <= :endDate]     -- jika ada query param
ORDER BY dtTimeFull DESC
```

Response: JSON array dari recordset (identik).

---

### Komponen 5: Routing

#### [MODIFY] `routes/api.php`

```php
Route::middleware('keycloak.jwt')->group(function () {
    Route::get('/shiftloaddump', [ShiftLoadDumpController::class, 'index']);
});
```

---

### Komponen 6: CORS Configuration

#### [MODIFY] `config/cors.php`

Set `allowed_origins` ke `['*']` untuk mereplikasi perilaku `cors()` default Express.

---

## Tahapan Implementasi

1. **Install Laravel** via Composer di `backend-laravel/`
2. **Install dependency** `firebase/php-jwt`
3. **Konfigurasi `.env`** dengan nilai dari backend Node.js
4. **Buat Middleware** `KeycloakJwtMiddleware`
5. **Daftarkan Middleware** di `bootstrap/app.php`
6. **Buat Controller** `ShiftLoadDumpController`
7. **Konfigurasi Route** di `routes/api.php`
8. **Konfigurasi CORS** di `config/cors.php`
9. **Test** endpoint dengan token Keycloak valid

---

## Open Questions

> [!IMPORTANT]
> **Q1: Prefix `/api`?**  
> Apakah endpoint di Laravel boleh menggunakan prefix default `/api/shiftloaddump`, atau harus tetap `/shiftloaddump` persis seperti Node.js?

> [!IMPORTANT]
> **Q2: PHP Extension sqlsrv?**  
> Apakah environment lokal/server tujuan sudah memiliki `php_sqlsrv` dan `php_pdo_sqlsrv` extension? Jika belum, perlu instalasi manual.

---

## Verification Plan

### Automated (via `php artisan serve`)
```bash
# Jalankan server
php artisan serve --port=3000

# Test tanpa token (harus 401)
curl http://localhost:3000/api/shiftloaddump

# Test dengan token valid Keycloak (harus return JSON data)
curl -H "Authorization: Bearer <token>" http://localhost:3000/api/shiftloaddump

# Test dengan filter tanggal
curl -H "Authorization: Bearer <token>" \
  "http://localhost:3000/api/shiftloaddump?startDate=2024-01-01&endDate=2024-12-31"
```

### Manual
- Bandingkan response JSON dari backend Node.js dan Laravel — harus identik
- Pastikan field names sama: `dtTimeFull`, `Truck`, `Shovel`, `MaterialTonnage`, `MaterialVolume`
