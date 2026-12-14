# Self-host RustDesk + MeshCentral (Docker)

Panduan ini untuk satu host Docker Linux di belakang Cloudflare. Contoh:
`rustdesk.example.com` dan `mesh.example.com`. Ganti dengan domain kamu.

Tidak ada kunci/secret dalam dokumen ini. Kunci publik RustDesk memang boleh
dibagikan ke klien; kunci **privat** (`id_ed25519`) dan password admin
MeshCentral tidak boleh masuk git atau folder `public/`.

## 0. DNS dan firewall

| Nama | Cloudflare | Alasan |
|---|---|---|
| `rustdesk.example.com` | **DNS only** (abu-abu) | Cloudflare HTTP proxy tidak meneruskan `21116/UDP`; RustDesk butuh TCP+UDP mentah. |
| `mesh.example.com` | Proxied (oranye) boleh | MeshCentral memakai WebSocket di 443, didukung Cloudflare. |

Buka port host untuk RustDesk (contoh UFW):

```sh
sudo ufw allow 21115/tcp comment 'RustDesk NAT test'
sudo ufw allow 21116/tcp comment 'RustDesk hole punch'
sudo ufw allow 21116/udp comment 'RustDesk ID/heartbeat'
sudo ufw allow 21117/tcp comment 'RustDesk relay'
# Hanya kalau web client dipakai:
sudo ufw allow 21118/tcp
sudo ufw allow 21119/tcp
```

Port 80 di host sudah dipakai nginx TRACKER-ASSET, jadi MeshCentral tidak
mendapat `80:80` — redirect HTTP dimatikan (`REDIR_PORT=0`) dan hanya HTTPS.

### Kalau aplikasi dilayani Cloudflare Tunnel

Di deployment ini TRACKER-ASSET berjalan di belakang `cloudflared` (tunnel
"TRACKER"), jadi subdomain `mesh` cukup ditambahkan sebagai Public Hostname di
tunnel yang sama:

- Subdomain `mesh`, domain aplikasi, service **HTTPS** ke
  `https://<ip-lan-host>:443` (pakai IP LAN host, bukan `localhost`, supaya
  tetap benar juga kalau connector berjalan di container).
- Aktifkan **No TLS Verify** karena sertifikat MeshCentral self-signed.
- Jangan buat record A sendiri untuk `mesh`: route tunnel membuat CNAME-nya.

RustDesk **tidak bisa** lewat tunnel: protokolnya TCP/UDP mentah di
`21115-21117` (`21116/UDP` wajib). Kalau server di belakang NAT, forward port
itu di router ke host Docker lalu buat A record **DNS-only** `rustdesk` ke IP
publik. Kalau ISP memakai CGNAT (WAN IP router berbeda dari IP publik yang
terlihat dari internet), port forwarding tidak mungkin dan server RustDesk
harus ditaruh di VPS ber-IP publik.

## 1. RustDesk Server OSS

```sh
sudo mkdir -p /opt/rustdesk/data
cd /opt/rustdesk
```

`compose.yml`:

```yaml
services:
  hbbs:
    container_name: hbbs
    image: rustdesk/rustdesk-server:latest
    command: hbbs
    volumes:
      - ./data:/root
    network_mode: host
    depends_on:
      - hbbr
    restart: unless-stopped

  hbbr:
    container_name: hbbr
    image: rustdesk/rustdesk-server:latest
    command: hbbr
    volumes:
      - ./data:/root
    network_mode: host
    restart: unless-stopped
```

`network_mode: host` hanya untuk Docker di Linux. Setelah container jalan:

```sh
docker compose up -d
cat /opt/rustdesk/data/id_ed25519.pub     # ini KEY untuk klien
docker logs hbbs --tail 50
```

Backup `/opt/rustdesk/data` (berisi `id_ed25519` privat) ke lokasi privat.
Kalau mau memakai kunci sendiri, taruh `id_ed25519` + `id_ed25519.pub` di
`./data` **sebelum** `up` pertama; jangan pernah menaruh kunci privat di
`public/downloads` (itu persis kesalahan lama yang sudah dicegah oleh
`scripts/check-sensitive-paths.sh`).

### Konfigurasi klien RustDesk

Di klien: Menu ⋮ → Network → unlock → isi **ID Server** dengan
`rustdesk.example.com` dan **Key** dengan isi `id_ed25519.pub`. Relay bisa
kosong (auto dari ID server) atau diisi `rustdesk.example.com:21117`.

Untuk deploy massal, tulis `%APPDATA%\RustDesk\config\RustDesk2.toml` pada
user yang sama dengan tray agent TRACKER (agent 1.7.56 membaca `id` dari file
ini dan melaporkannya sebagai `rustdesk_id`):

```toml
rendezvous_server = 'rustdesk.example.com'
nat_type = 1
serial = 0

[options]
custom-rendezvous-server = 'rustdesk.example.com'
relay-server = 'rustdesk.example.com:21117'
key = '<ISI id_ed25519.pub>'
```

Jangan memakai `rustdesk.exe --get-id` untuk deteksi: pada klien yang belum
terkonfigurasi perintah itu membuka jendela GUI, bukan mencetak ID.

Verifikasi: klien menampilkan ID, koneksi lintas perangkat berhasil, dan
Live Fleet menampilkan status **Ready** untuk RustDesk setelah scan terbaru.

## 2. MeshCentral

```sh
sudo mkdir -p /opt/meshcentral
cd /opt/meshcentral
```

`compose.yml`:

```yaml
services:
  meshcentral:
    image: ghcr.io/ylianst/meshcentral:latest
    environment:
      - HOSTNAME=mesh.example.com
      - DYNAMIC_CONFIG=true
      - ALLOW_NEW_ACCOUNTS=true   # set false setelah admin pertama dibuat
      - PORT=443
      - REDIR_PORT=0              # port 80 dipakai nginx TRACKER-ASSET
    volumes:
      - meshcentral-data:/opt/meshcentral/meshcentral-data
      - meshcentral-files:/opt/meshcentral/meshcentral-files
      - meshcentral-web:/opt/meshcentral/meshcentral-web
      - meshcentral-backups:/opt/meshcentral/meshcentral-backups
    ports:
      - "443:443"
    restart: unless-stopped
    healthcheck:
      test: ["CMD", "curl", "-k", "--fail", "https://localhost:443/health.ashx"]
      interval: 30s
      timeout: 5s
      start_period: 10s
      retries: 3

volumes:
  meshcentral-data:
  meshcentral-files:
  meshcentral-web:
  meshcentral-backups:
```

```sh
docker compose up -d
docker compose logs -f meshcentral
```

Langkah pertama:

1. Buka `https://mesh.example.com`, daftarkan akun admin pertama.
2. Ubah `ALLOW_NEW_ACCOUNTS=false`, lalu `docker compose up -d` lagi.
3. Aktifkan MFA untuk admin, buat mesh, lalu unduh **agent Windows** dari UI
   (Devices → Add device) dan pasang di laptop target. Agent terhubung lewat
   `wss://mesh.example.com/agent.ashx`.
4. Opsi: di laptop, `meshagent -nodeid` mencetak node id hex. ID inilah yang
   dipakai MeshCentral untuk tautan `?viewmode=11&gotonode=<id>`.

Catatan Cloudflare: TLS bisa di-terminate di Cloudflare (mode **Full** untuk
sertifikat self-signed origin, atau **Full (strict)** kalau sertifikat origin
dipasang), dan WebSocket harus diizinkan. Kalau terminasi TLS di proxy depan,
tambahkan `TLS_OFFLOAD=true` dan `TRUSTED_PROXY=<ip proxy>` sesuai dokumentasi
image. `REVERSE_PROXY` dipakai bila perlu `certUrl` khusus.

## 3. Menghubungkan ke TRACKER-ASSET

Tambahkan di `.env` aplikasi:

```dotenv
MESHCENTRAL_URL=https://mesh.example.com
```

Lalu hapus cache config (di container app):

```sh
php artisan config:clear
# atau: docker compose exec app php artisan config:clear
```

Perilaku dropdown sekarang:

- **RustDesk** — membuka `rustdesk://<id>` memakai ID yang dilaporkan agent
  dari `RustDesk2.toml`. Tanpa ID, dropdown menjelaskan hal itu.
- **MeshCentral** — membuka konsol di `MESHCENTRAL_URL?viewmode=11`. Saat node
  id tersedia di telemetry, tautan menyertakan `&gotonode=<id>`.
- **UltraViewer** — tidak berubah; tetap baca kredensial live lewat agent.

Agent **1.7.56** sudah melaporkan `remote_tools` dan `rustdesk_id`; node id
MeshCentral belum dilaporkan agent, jadi tanpa itu operator memilih perangkat
di konsol setelah halaman terbuka.

## 4. Checklist keamanan

- [ ] `id_ed25519` (privat) dibackup privat, tidak pernah di `public/` atau git.
- [ ] `id_ed25519.pub` (KEY) didistribusikan ke klien; ini memang publik.
- [ ] `ALLOW_NEW_ACCOUNTS=false` setelah admin pertama, MFA aktif.
- [ ] DNS RustDesk **DNS-only** di Cloudflare; firewall hanya port yang perlu.
- [ ] `.env` chmod 600; tidak ada password/kunci di dokumen atau repository.
- [ ] Build agent 1.7.56 di-upload di `/agent/releases` lalu di-push ke fleet
      lewat UI (tidak otomatis dari repo).

## Referensi

- RustDesk: https://rustdesk.com/docs/en/self-host/rustdesk-server-oss/install/
- MeshCentral Docker: https://github.com/Ylianst/MeshCentral/blob/master/docker/README.md
- Integrasi dropdown: [`remote-dropdown.md`](remote-dropdown.md)
