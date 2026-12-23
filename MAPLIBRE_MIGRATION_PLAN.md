# MapLibre GL JS Migration Plan (Preserve All Features)

## 1. Overview
Migration from Leaflet to MapLibre GL JS for the main map renderer. The backend (Laravel, PostGIS, GeoServer WMS proxy) **does not change**. Only the frontend `resources/views/frontend/map.blade.php` is rewritten.

## 2. Database & Backend (unchanged)
- Tabel `layers`, `basemaps`, `users`, kolom `geom` di PostGIS tetap.
- Endpoint Laravel: `/api/map/wms-tile`, `/api/map/table`, `/api/map/identify`, `/api/map/feature`, `/api/map/update` tetap dipakai.
- `GEOSERVER_URL` di `.env` tetap digunakan sebagai proxy.
- Fitur WFS-T edit via `map.proxy.update` tetap jalan (POST JSON ke Laravel, Laravel update langsung ke PostGIS, **bukan** ke GeoServer WFS-T).

## 3. Frontend Changes (single file: `resources/views/frontend/map.blade.php`)

### 3.1 Head — Leaflet → MapLibre
- **Ganti**: `<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />`
  + `<link rel="stylesheet" href="https://unpkg.com/maplibre-gl@3.6.0/dist/maplibre-gl.css" />`
- **Ganti**: `<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js">` + leaflet CSS/JS
  + `<script src="https://unpkg.com/maplibre-gl@3.6.0/dist/maplibre-gl.js"></script>`
  + MapLibre CSS link di atas, dan opsional `maplibre-gl.css` untuk basemap.

### 3.2 Alpine `mapHandler` data — minimal change
- **Ganti**: `wmsLayers: {}` tetap (pakai obyek kita).
- **Tambah**: `map` property awal `null`.
- **Hapus**: Referensi `this.map.pm` (Geoman controls) dari `initMap`.
- **Tambah**: `maplibre` object setelah map dibuat.

### 3.3 `initMap()` — Leaflet → MapLibre
- **Ganti**: `L.map('map', ...)` → `new maplibregl.Map({ container: 'map', ... })`.
- **Ganti**: `L.tileLayer(...)` OSM → `map.setStyle('https://api.maptiler.com/maps/streets-vector/vector.json?key=YOUR_KEY')` (opsional) atau biarkan peta kosong lalu tambah layer WMS manual.
- **Ganti**: `this.map.pm.addControls({...})` → hapus atau gantikan pakai kontrol MapLibre manual (untuk saat ini hanya butas draw, jadi hilangkan saja).
- **Ganti**: `this.map.on('click', ...)` → `map.on('click', ...)` tetap (event naming mirip).
- **Ganti**: `this.map.on('zoomend', ...)` → tetap.
- **Ganti**: `leafletImage(this.map, ...)` → ganti dengan `map.getCanvas().toDataURL('image/png')` atau ekspor canvas manual.

### 3.4 `changeBasemap(url)` — Leaflet → MapLibre
- **Ganti**: `this.map.removeLayer(this.currentBasemap)` + `L.tileLayer(url).addTo(this.map)` → `map.setStyle(url)` jika pakai style URL MapLibre, atau hapus layer lama + tambah `map.addLayer(new maplibregl.RasterLayer('layer', url))` jika pakai tile URL mentah.

### 3.5 `updateLayer(layer)` — WMS tile via proxy
- **Ganti**: `L.tileLayer.wms(...)` → Buat `new maplibregl.RasterLayer('layer-id', url)` dengan params CQL_FILTER disisipkan ke URL tile (`?cql_filter=...`).
- **Catatan**: WMS tile proxy tetap dipakai (`{{ route('map.api.wms-tile') }}`) tapi sekarang dipakai di MapLibre raster layer.

### 3.6 `applyCqlFilter(layerData)` — CQL filter
- **Ganti**: `leafletLayer.setParams({ CQL_FILTER: ... })` → Update URL raster layer dengan parameter `cql_filter`.

### 3.6 `highlightGeometry(geometry)` — Highlight fitur
- **Ganti**: `L.geoJSON(geometry, ...)` → `map.addSource('temp-source', { type: 'geojson', data: geometry })` + `map.addLayer({ id: 'highlight', type: 'fill', source: 'temp-source', paint })`. Atau pakai `map.setFilter` jika sudah layer ada.

### 3.7 `zoomToLayer(layer)` — Zoom ke layer
- **Tetap pakai**: `fetch ...` endpoint `map.api.layer-bounds` untuk ambil bbox, lalu `map.fitBounds(bounds)` atau `map.setMaxBounds`. Tidak butah ubah logika.

### 3.8 `exportPng()` — Export PNG
- **Ganti**: `leafletImage(this.map, ...)` → `const dataURL = map.getCanvas().toDataURL('image/png')` lalu buat link download seperti lama.

### 3.9 `importFile(detail)` — Import GeoJSON/SHP/KML
- **Tetap pakai**: Logika parsing GeoJSON/SHP/KML (sama), hanya setelah `geojson` dibuat, tambah ke MapLibre source:
  ```js
  map.getSource('import-layer')?.setData(geojson);
  // atau create source baru jika belum ada
  ```

### 3.10 `saveFeatureWfst(layerId, row, changedCol, newValue)` — Edit atribut
- **Tetap pakai**: Fetch POST ke `{{ route('map.proxy.update') }}` sama persis, hanya ensure Content-Type JSON dan CSRF token. Tidak butah ubah.

### 3.11 `refreshWms(layerId)` — Refresh tile
- **Ganti**: `this.wmsLayers[layerId].setParams({ _t: ... })` → `if (this.map.getLayer(layerId)) this.map.getLayer(layerId).setProps({ source: ... });` atau reload source data.

### 3.12 `identifyFeature(latlng, layerId)` — Identifikasi klik
- **Ganti**: Query WMS GetFeatureInfo proxy → pakai `map.querySourceFeatures('layer-id', { filter })` jika pakai source GeoJSON/MVT, atau tetap pake endpoint proxy Laravel tapi ambil result dari MapLibre query.

### 3.13 `createPopup(latlng, title, properties)` — Popup
- **Tetap pakai**: Helper `getGoogleDriveImageUrl` sama, hanya tampilkan di `new maplibregl.Popup()` atau biarkan HTML manual di atas canvas.

### 3.14 `fetchTableData()` — Table atribut
- **Tetap pakai**: Semua logika fetch dari `{{ route('map.api.table') }}` sama, hanya data yang datang berubah (GeoJSON vs gambar). Table Livewire tetap pakai data JSON dari endpoint.

### 3.15 `fetchTableData()`, `openAttributeTable()`, `resetTable()`, `selectFeature()` — Livewire/Alpine
- **Tetap pakai**: Semua handler Alpine `mapHandler` data dan Livewire `x-data`/`x-init`/`@refresh-layer-wms.window` dll tetap sama persis. Hanya mapping data masuk/keluar yang berubah.

## 4. Langkah Migrasi (roadmap)

1. **Backup**: `resources/views/frontend/map.blade.php` -> `map.blade.php.bak`
2. **Edit head**: Ganti Leaflet CSS/JS dengan MapLibre.
3. **Edit initMap**: Tulis ulang `initMap()` pakai MapLibre API, tetapkan `map = new maplibregl.Map({container: 'map', center: [...], zoom: ...})`. Tambahkan layer OSM dasar atau biarkan kosong.
4. **Hapus Geoman**: Hapus `<link>` dan `<script>` Geoman dari head. Hapus `this.map.pm.addControls({...})` dari initMap.
5. **Ubah `changeBasemap`**: Ganti implementasi removeLayer + L.tileLayer dengan `map.setStyle()` atau RasterLayer.
6. **Ubah `updateLayer`**: Ganti `L.tileLayer.wms` dengan `map.addLayer(new maplibregl.RasterLayer(id, url + params))`.
7. **Ubah `applyCqlFilter`**: Update params raster layer.
8. **Ubah `highlightGeometry`**: Ganti L.geoJSON dengan MapLibre source/layer.
9. **Ubah `exportPng`**: Ganti leafletImage dengan `map.getCanvas().toDataURL()`.
10. **Ubah `importFile`**: Setelah geojson dibangun, set ke MapLibre source.
11. **Ubah `identifyFeature`**: Kalau masih butah proxy WMS, terus pake yang lama; kalau sudah pakai source, pake `map.querySourceFeatures`.
12. **Ubah `createPopup`**: Helper `getGoogleDriveImageUrl` tetap, tampilkan di Popup MapLibre.
12. **Test**: Refresh halaman, cek layer, klik, filter, edit, export.
13. **Bersihkan**: Hapus referensi Leaflet yang tidak perlu, compile `npm run build`.

## 5. Catatan Penting
- **Database tidak berubah**: Tidak ada migrasi tabel/kolom.
- **Backend Laravel tidak berubah**: Endpoint sama, hanya respons bisa berubah dari HTML/gambar ke JSON/geojson tergantung fitur.
- **Fitur WFS-T edit**: Masih jalan via `map.proxy.update` POST ke Laravel, Laravel update langsung ke PostGIS.
- **Jika butas performansi layer besar**: SetelahMigrasi MVP, bisa tambah endpoint `ST_AsMVT`/`ST_AsGeoJSON` dan pindah ke vector tiles di MapLibre, tapi ini opsional dan bisa ditangani setelah versi awal stabil.

## 6. Checklist Setelah Migrasi
- [ ] Halaman `http://geodingis.test/` muncul dengan peta MapLibre (bukan blank).
- [ ] Layer muncul di sidebar + centang menampilkan/hilang.
- [ ] Klik fitur muncul popup dengan data properti.
- [ ] Filter CQL aktif di peta + table filter.
- [ ] Tombol zoom, reset view, export PNG jalan.
- [ ] Import file (GeoJSON/SHP/KML) jalan.
- [ ] Edit atribut (saveFeatureWfst) berhasil menyimpan dan refresh tabel.
- [ ] Identifikasi fitur klik muncul popup.
- [ ] Table atribut muncul dan pagination bekerja.