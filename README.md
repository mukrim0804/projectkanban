# Engineering Kanban Workbench — Laravel 13 + Inertia.js + Vue 3 + Pinia

Live Demo Portofolio standalone untuk **`kanban.mukrim.my.id`** yang mendemonstrasikan arsitektur interaktif **Zero-Spinner Inertia Hydration → Pinia Optimistic UI → Laravel Fractional Indexing** dalam pola **Zero-Auth Sandbox** yang ramah *shared hosting* cPanel murah (tanpa Node.js/SSR di server).

---

## Arsitektur Hybrid Inertia + Pinia

```mermaid
flowchart LR
    A["GET / (Initial Load)"] --> B["Laravel BoardController@index"]
    B -->|"Inertia Props (initialColumns, members)"| C["Kanban/Index.vue"]
    C -->|"hydrate(props) · 0 extra fetch"| D["Pinia useKanbanStore"]
    D -->|"Drag Card (0ms Optimistic UI)"| E["Snapshot + Instant DOM Update"]
    E -->|"Background PATCH /kanban/issues/{id}/move"| F["MoveIssueController + IssuePositionService"]
    F -->|"200 OK (1 UPDATE / Auto-Rebalance)"| G["Commit Position + Telemetry SYNCED"]
    F -->|"500 / 422 (Simulate API Failure)"| H["Restore Deep Snapshot + Telemetry ROLLBACK"]
```

---

## Fitur & Bukti Teknis Utama

1. **Zero-Spinner Initial Hydration (Inertia.js)**
   - Data awal 4 kolom (`Backlog`, `In Progress`, `Review`, `Done`), 5 dummy engineers, dan 10 tiket (`DEV-101` s/d `DEV-110`) langsung masuk melalui Inertia props pada respons HTML pertama (`0 extra fetch`).
2. **Pinia Optimistic UI + Automatic Rollback**
   - Sebelum `vuedraggable` memutasi array, Pinia menyimpan *deep snapshot*. Perpindahan kartu terjadi seketika (**0 ms**), sementara `Axios` menyinkronkan ke Laravel di latar belakang.
   - Aktifkan sakelar **Simulate API Failure** untuk memaksa server mengembalikan **HTTP 500** sungguhan dan menyaksikan kartu melenting kembali ke posisi awal disertai animasi & notifikasi rollback.
3. **Laravel Fractional Indexing (`DECIMAL(20, 10)`) + Auto-Rebalancing**
   - Dikelola di `app/Services/IssuePositionService.php` dengan `Brick\Math\BigDecimal` (presisi 10 desimal tanpa ketergantungan ekstensi `bcmath`).
   - Menyisipkan kartu di antara posisi `1000` dan `2000` cukup mengeksekusi **1 query `UPDATE`** menjadi `1500.0000000000`.
   - Jika jarak posisi menyempit di bawah `< 0.00001`, kolom target otomatis dirapikan ulang (`1000, 2000, 3000, ...`) dalam satu `DB::transaction()`.
4. **Filter & Pencarian Reaktif (Pinia Getters — 0 ms)**
   - Menyaring berdasarkan kata kunci, tipe (`Feature`, `Bug`, `Refactor`), prioritas (`Urgent`, `High`, `Medium`, `Low`), dan assignee langsung di klien.
5. **Slide-Over Detail Drawer, Quick Create & Mobile-Ready**
   - Klik kartu untuk mengedit detail, memindah status kolom, atau menghapus tiket tanpa reload. Responsif penuh di mobile dengan *Quick Column Tabs* & *horizontal snap-scroll*.
6. **Zero-Auth Sandbox & Anti-Spam**
   - Isolasi per pengunjung menggunakan `sandbox_token` dari sesi Laravel, dilengkapi tombol **Reset Demo** (cooldown anti-spam), IP rate limiter, batas kuota tiket, serta perintah `php artisan kanban:prune-sandboxes`.

---

## Menjalankan Secara Lokal

```bash
composer install
npm install
php artisan migrate
npm run dev
php artisan serve
```

Untuk verifikasi automated tests:

```bash
php artisan test
```

---

## Deployment Ramah Shared Hosting cPanel (Tanpa Node.js / Tanpa SSR)

1. Jalankan build statis di komputer lokal (pastikan `public/hot` **tidak** ada):
   ```bash
   npm run build
   ```
2. Hasil kompilasi Vue 3 + Pinia + Tailwind CSS berada di `public/build/` (`manifest.json` + file `.js`/`.css` statis).
3. Pisahkan aplikasi ke direktori server (mis. `/home/<user>/demo_kanban`) dan salin isi `public/` ke document root subdomain `kanban.mukrim.my.id`.
4. Sesuaikan `.env` produksi (`APP_ENV=production`, `APP_DEBUG=false`, kredensial MySQL, `SESSION_DRIVER=file`, `CACHE_STORE=file`), lalu jalankan migrasi & cache.

---

## Tech Stack

- **Backend:** Laravel 13, PHP 8.3, `inertiajs/inertia-laravel`, `brick/math`, MySQL / SQLite
- **Frontend:** Vue 3 (Composition API `<script setup>`), `@inertiajs/vue3`, Pinia, Tailwind CSS v4, `vuedraggable`, Lucide Icons
- **Build Tool (Lokal):** Vite 8 (`npm run build` → static `public/build/`)
- **Testing:** PHPUnit 12 Feature Tests
