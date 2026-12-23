<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=5, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>GEODIN GIS | Dashboard</title>

    <link rel="stylesheet" href="https://unpkg.com/maplibre-gl@5.6.0/dist/maplibre-gl.css" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    <script src="https://unpkg.com/maplibre-gl@5.6.0/dist/maplibre-gl.js" crossorigin="anonymous"></script>
    <script src="https://unpkg.com/@turf/turf@6.5.0/turf.min.js" crossorigin="anonymous"></script>
    <script src="https://unpkg.com/@mapbox/togeojson@0.16.2/togeojson.js"></script>
    <script src="https://unpkg.com/jszip@3.10.1/dist/jszip.min.js"></script>
    <script src="https://unpkg.com/shpjs@6.2.0/dist/shp.min.js"></script>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles

    <style>
        #map {
            height: 100vh;
            height: 100dvh;
            width: 100%;
            z-index: 1;
        }

        html,
        body {
            overscroll-behavior: none;
            -webkit-text-size-adjust: 100%;
        }

        [x-cloak] {
            display: none !important;
        }

        .custom-scrollbar {
            -webkit-overflow-scrolling: touch;
        }

        .custom-scrollbar::-webkit-scrollbar {
            width: 4px;
            height: 4px;
        }

        .custom-scrollbar::-webkit-scrollbar-thumb {
            background: #cbd5e1;
            border-radius: 10px;
        }

        .custom-scrollbar::-webkit-scrollbar-track {
            background: #f1f5f9;
        }

        .maplibregl-popup-content {
            margin: 12px;
            line-height: 1.4;
            width: auto !important;
            max-width: 320px;
            border-radius: 12px;
            padding: 12px;
        }
        .maplibregl-popup-close-button {
            font-size: 18px;
            padding: 4px 8px;
            color: #64748b;
        }

        .popup-scroll-container {
            max-height: 280px;
            overflow-y: auto;
            padding-right: 8px;
        }

        .popup-item {
            margin-bottom: 6px;
            border-bottom: 1px solid #f1f5f9;
            padding-bottom: 2px;
        }

        .popup-label {
            font-weight: 800;
            text-transform: uppercase;
            font-size: 9px;
            color: #64748b;
            display: block;
        }

        .popup-value {
            font-size: 11px;
            color: #1e293b;
            display: block;
        }

        .progress-bar-value {
            animation: indeterminate 1.5s infinite linear;
            transform-origin: 0% 50%;
        }

        @keyframes indeterminate {
            0% {
                transform: translateX(0) scaleX(0);
            }

            40% {
                transform: translateX(0) scaleX(0.4);
            }

            100% {
                transform: translateX(100%) scaleX(0.5);
            }
        }

        /* Highlight fitur terpilih di peta */
        .highlight-pulse {
            animation: highlightPulse 1.5s ease-in-out infinite;
        }

        @keyframes highlightPulse {
            0%, 100% { stroke-opacity: 1; fill-opacity: 0.35; }
            50% { stroke-opacity: 0.45; fill-opacity: 0.08; }
        }

        /* Modal Preview Gambar */
        #imagePreviewModal {
            display: none;
            position: fixed;
            inset: 0;
            z-index: 99999;
            background: rgba(0, 0, 0, 0.85);
            backdrop-filter: blur(8px);
            -webkit-backdrop-filter: blur(8px);
            align-items: center;
            justify-content: center;
            flex-direction: column;
            animation: modalFadeIn 0.25s ease;
        }

        #imagePreviewModal.active {
            display: flex;
        }

        #imagePreviewModal img {
            max-width: 90vw;
            max-height: 80vh;
            border-radius: 12px;
            box-shadow: 0 25px 60px rgba(0, 0, 0, 0.5);
            object-fit: contain;
        }

        #imagePreviewModal .modal-controls {
            display: flex;
            gap: 12px;
            margin-top: 16px;
        }

        #imagePreviewModal .modal-btn {
            padding: 8px 20px;
            border-radius: 10px;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            border: none;
            transition: all 0.2s;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        #imagePreviewModal .btn-close-modal {
            background: rgba(255, 255, 255, 0.15);
            color: white;
        }

        #imagePreviewModal .btn-close-modal:hover {
            background: rgba(255, 255, 255, 0.3);
        }

        #imagePreviewModal .btn-open-tab {
            background: #3b82f6;
            color: white;
        }

        #imagePreviewModal .btn-open-tab:hover {
            background: #2563eb;
        }

        @keyframes modalFadeIn {
            from { opacity: 0; transform: scale(0.95); }
            to { opacity: 1; transform: scale(1); }
        }
    </style>
</head>

<body x-data="mapHandler()" x-init="initMap()" class="bg-white overflow-hidden"
    @toggle-layer.window="updateLayer($event.detail.layer)" @open-table.window="openAttributeTable($event.detail.layer)"
   
    @refresh-layer-wms.window="refreshWms($event.detail.layerId)"
    @change-basemap.window="changeBasemap($event.detail.url)" @apply-cql.window="applyCqlFilter($event.detail.layer)"
    @zoom-to-layer.window="zoomToLayer($event.detail.layer)">

    <button @click="sidebarOpen = true" x-show="!sidebarOpen" x-transition
        class="fixed top-4 left-4 z-[1002] bg-[#0f172a] text-white w-10 h-10 rounded-xl shadow-xl flex items-center justify-center hover:bg-blue-600 transition-all">
        <i class="fa-solid fa-bars"></i>
    </button>

    <livewire:map-sidebar />

    <div id="map"></div>

    <div class="fixed top-4 left-1/2 -translate-x-1/2 z-[1000] flex items-center gap-1 bg-white/95 backdrop-blur border border-slate-200 rounded-2xl shadow-xl p-1.5">
        <button @click="isGlobe=false; map.setProjection({type:'mercator'}); _removeSky(); if(!is3D){map.setTerrain(null);}"
            :class="!isGlobe ? 'bg-[#0f172a] text-white shadow' : 'text-slate-600 hover:bg-slate-100'"
            class="px-3 py-2 rounded-xl text-[11px] font-bold transition-all">Datar</button>
        <button @click="toggleGlobe()"
            :class="isGlobe ? 'bg-[#0f172a] text-white shadow' : 'text-slate-600 hover:bg-slate-100'"
            class="px-3 py-2 rounded-xl text-[11px] font-bold transition-all flex items-center gap-1.5"><i class='fa-solid fa-earth-americas text-[10px]'></i>Globe</button>
        <button @click="toggle3D()"
            :class="is3D ? 'bg-[#0f172a] text-white shadow' : 'text-slate-600 hover:bg-slate-100'"
            class="px-3 py-2 rounded-xl text-[11px] font-bold transition-all">Terrain 3D</button>
    </div>

    <div class="fixed bottom-4 left-3 md:top-4 md:right-14 md:bottom-auto md:left-auto flex flex-col gap-2 z-[1000] transition-all">
        <button @click="map.zoomIn()" title="Zoom In"
            class="w-9 h-9 md:w-10 md:h-10 bg-white border rounded-xl shadow-lg flex items-center justify-center text-slate-600 hover:text-blue-600">
            <i class="fa-solid fa-plus text-xs md:text-sm"></i>
        </button>
        <button @click="map.zoomOut()" title="Zoom Out"
            class="w-9 h-9 md:w-10 md:h-10 bg-white border rounded-xl shadow-lg flex items-center justify-center text-slate-600 hover:text-blue-600">
            <i class="fa-solid fa-minus text-xs md:text-sm"></i>
        </button>
        <button @click="resetView()" title="Reset Center"
            class="w-9 h-9 md:w-10 md:h-10 bg-white border rounded-xl shadow-lg flex items-center justify-center text-slate-600 hover:text-emerald-600">
            <i class="fa-solid fa-house-chimney text-xs md:text-sm"></i>
        </button>

        <button @click="exportPng()" title="Export PNG"
            class="w-9 h-9 md:w-10 md:h-10 bg-white border rounded-xl shadow-lg flex items-center justify-center text-slate-600 hover:text-indigo-600">
            <i class="fa-solid fa-camera text-xs md:text-sm"></i>
        </button>
    </div>

    <div x-show="toastVisible" x-transition.opacity.duration.300ms x-cloak :class="toastColor"
        class="fixed top-5 right-5 z-[9999] text-white px-6 py-3 rounded-lg shadow-2xl flex items-center gap-3 font-medium transition-all">
        <i x-show="toastColor === 'bg-emerald-500'" class="fa-solid fa-circle-check text-xl"></i>
        <i x-show="toastColor === 'bg-red-500'" class="fa-solid fa-circle-exclamation text-xl"></i>
        <span x-text="toastMessage"></span>
    </div>

    @include('partials.attribute-table')

    <!-- Modal Preview Gambar -->
    <div id="imagePreviewModal" onclick="if(event.target===this)closeImagePreview()">
        <img id="previewModalImg" src="" alt="Preview">
        <div class="modal-controls">
            <button class="modal-btn btn-close-modal" onclick="closeImagePreview()">
                <i class="fa-solid fa-xmark"></i> Tutup
            </button>
            <button class="modal-btn btn-open-tab" onclick="window.open(document.getElementById('previewModalImg').src, '_blank')">
                <i class="fa-solid fa-up-right-from-square"></i> Buka Tab Baru
            </button>
        </div>
    </div>

    <script>
        // Fungsi global untuk modal preview gambar
        function layerColor(id) {
            const palette = ['#22d3ee','#60a5fa','#f97316','#a78bfa','#34d399','#f43f5e','#eab308','#2dd4bf','#fb7185','#818cf8'];
            let h = 0; const s = String(id || '');
            for (let i = 0; i < s.length; i++) h = ((h << 5) - h) + s.charCodeAt(i);
            return palette[Math.abs(h) % palette.length];
        }
        function openImagePreview(imgUrl) {
            const modal = document.getElementById('imagePreviewModal');
            const img = document.getElementById('previewModalImg');
            img.src = imgUrl;
            modal.classList.add('active');
        }
        function closeImagePreview() {
            const modal = document.getElementById('imagePreviewModal');
            modal.classList.remove('active');
            document.getElementById('previewModalImg').src = '';
        }
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') closeImagePreview();
        });
        document.addEventListener('alpine:init', () => {
                Alpine.data('mapHandler', () => ({
                    map: null,
                    sidebarOpen: window.innerWidth >= 768,
                    isLoading: false,
                    showTable: false,
                    isResizing: false,
                    tableHeight: Math.min(300, Math.round(window.innerHeight * 0.4)),
                    is3D: false,
                    isGlobe: true,

                    activeTableName: '',
                    activeRowId: null,
                    tableData: [],
                    tableColumns: [],

                    tableSearch: '',
                    searchTimeout: null,
                    tablePage: 1,
                    lastPage: 1,
                    totalData: 0,
                    isFilteredByMap: false,

                    wmsLayers: {},
                    cqlFilters: {},
                    currentBasemap: null,
                    highlightLayer: null,
                    activePopup: null,
                    pendingPopupHandler: null,
                    pendingLayerOps: {},

                    toastVisible: false,
                    toastMessage: '',
                    toastColor: 'bg-emerald-500',

                    importedLayers: [],

                    async importFile(detail) {
                        const file = detail.file;
                        if (!file) return;
                        const ext = file.name.split('.').pop().toLowerCase();
                        this.showToast('Membaca ' + file.name + '...', 'success');
                        try {
                            let geojson = null;
                            if (ext === 'geojson' || ext === 'json') {
                                const text = await file.text();
                                geojson = JSON.parse(text);
                            } else if (ext === 'kml') {
                                const text = await file.text();
                                const doc = new DOMParser().parseFromString(text, 'text/xml');
                                geojson = toGeoJSON.kml(doc);
                            } else if (ext === 'kmz') {
                                const arrayBuffer = await file.arrayBuffer();
                                const zip = await JSZip.loadAsync(arrayBuffer);
                                const kmlFile = Object.values(zip.files).find(f => f.name.toLowerCase().endsWith('.kml'));
                                if (!kmlFile) throw new Error('No KML found in KMZ');
                                const text = await kmlFile.async('string');
                                const doc = new DOMParser().parseFromString(text, 'text/xml');
                                geojson = toGeoJSON.kml(doc);
                            } else if (ext === 'zip') {
                                const arrayBuffer = await file.arrayBuffer();
                                geojson = await shp(arrayBuffer);
                            } else {
                                this.showToast('Format tidak didukung', 'error');
                                return;
                            }

                            if (geojson && geojson.type === 'Feature') {
                                geojson = { type: 'FeatureCollection', features: [geojson] };
                            } else if (Array.isArray(geojson)) {
                                geojson = { type: 'FeatureCollection', features: geojson.flatMap(g => g.features || [g]) };
                            }
                            if (!geojson || !geojson.features || geojson.features.length === 0) {
                                this.showToast('Tidak ada fitur ditemukan', 'error');
                                return;
                            }

                            const id = 'import_' + Date.now() + '_' + Math.random().toString(36).slice(2, 7);
                            const color = '#3b82f6';
                            const total = geojson.features.length;
                            const withPopup = total <= 5000;
                            const renderer = null; // MapLibre renders on canvas

                            const sourceId = 'import-src-' + id;
                            const fillId = 'import-fill-' + id;
                            const lineId = 'import-line-' + id;
                            const pointId = 'import-point-' + id;
                            this.map.addSource(sourceId, { type: 'geojson', data: { type: 'FeatureCollection', features: [] } });
                            this.map.addLayer({ id: fillId, type: 'fill', source: sourceId, filter: ['==', ['geometry-type'], 'Polygon'], paint: { 'fill-color': color, 'fill-opacity': 0.15 } });
                            this.map.addLayer({ id: lineId, type: 'line', source: sourceId, paint: { 'line-color': color, 'line-width': 1.5, 'line-opacity': 0.9 } });
                            this.map.addLayer({ id: pointId, type: 'circle', source: sourceId, filter: ['==', ['geometry-type'], 'Point'], paint: { 'circle-radius': 5, 'circle-color': color, 'circle-stroke-color': '#fff', 'circle-stroke-width': 1, 'circle-opacity': 0.9 } });

                            const CHUNK = 1000;
                            let acc = [];
                            await new Promise((resolve) => {
                                let i = 0;
                                const addChunk = () => {
                                    const end = Math.min(i + CHUNK, total);
                                    for (; i < end; i++) acc.push(geojson.features[i]);
                                    this.map.getSource(sourceId).setData({ type: 'FeatureCollection', features: acc });
                                    if (i < total) requestAnimationFrame(addChunk); else resolve();
                                };
                                addChunk();
                            });

                            const item = { id, name: file.name, layer, visible: true, color, count: total, _popupHandler: null };
                            if (withPopup) {
                                const popupHandler = (e) => {
                                    if (!item.visible) return;
                                    const f = e.features && e.features[0];
                                    if (!f) return;
                                    const html = Object.entries(f.properties || {}).slice(0, 12).map(([k, v]) => `<div><b>${k}:</b> ${v ?? '-'}</div>`).join('');
                                    new maplibregl.Popup({ maxWidth: '300px' }).setLngLat(e.lngLat).setHTML(html).addTo(this.map);
                                };
                                [fillId, lineId, pointId].forEach(lid => this.map.on('click', lid, popupHandler));
                                item._popupHandler = popupHandler;
                            }

                            const layer = { sourceId, fillId, lineId, pointId };

                            this.importedLayers.push(item);
                            const bounds = this._geojsonBounds(geojson);
                            if (bounds) this.map.fitBounds(bounds, { padding: 50, maxZoom: 16 });
                            this.showToast(`Import berhasil: ${file.name} (${total.toLocaleString('id-ID')} fitur)`, 'success');
                        } catch (e) {
                            console.error(e);
                            this.showToast('Gagal import: ' + e.message, 'error');
                        }
                    },

                    toggleImport(id) {
                        const item = this.importedLayers.find(l => l.id === id);
                        if (!item) return;
                        item.visible = !item.visible;
                        const vis = item.visible ? 'visible' : 'none';
                        [item.layer.fillId, item.layer.lineId, item.layer.pointId].forEach(lid => {
                            if (this.map.getLayer(lid)) this.map.setLayoutProperty(lid, 'visibility', vis);
                        });
                    },

                    removeImport(id) {
                        const idx = this.importedLayers.findIndex(l => l.id === id);
                        if (idx === -1) return;
                        const item = this.importedLayers[idx];
                        [item.layer.fillId, item.layer.lineId, item.layer.pointId].forEach(lid => { if (this.map.getLayer(lid)) this.map.removeLayer(lid); });
                        if (this.map.getSource(item.layer.sourceId)) this.map.removeSource(item.layer.sourceId);
                        this.importedLayers.splice(idx, 1);
                    },

                    zoomImport(id) {
                        const item = this.importedLayers.find(l => l.id === id);
                        if (!item) return;
                        const src = this.map.getSource(item.layer.sourceId);
                        const data = src && src._data ? src._data : null;
                        if (!data) return;
                        const bounds = this._geojsonBounds(data);
                        if (bounds) this.map.fitBounds(bounds, { padding: 50, maxZoom: 18 });
                    },

                    _geojsonBounds(geojson) {
                        const coords = [];
                        const walk = (c) => {
                            if (!Array.isArray(c)) return;
                            if (typeof c[0] === 'number' && typeof c[1] === 'number') { coords.push(c); return; }
                            c.forEach(walk);
                        };
                        (geojson.features || []).forEach(f => { if (f.geometry) walk(f.geometry.coordinates); });
                        if (!coords.length) return null;
                        let minX=Infinity,minY=Infinity,maxX=-Infinity,maxY=-Infinity;
                        coords.forEach(([x,y]) => { if(x<minX)minX=x; if(y<minY)minY=y; if(x>maxX)maxX=x; if(y>maxY)maxY=y; });
                        return [[minX, minY], [maxX, maxY]];
                    },

                    normalizeFeatureId(rawId) {
                    if (!rawId) return null;
                    const str = String(rawId);
                    const dotIdx = str.lastIndexOf('.');
                    return dotIdx !== -1 ? str.slice(dotIdx + 1) : str;
                },

                showToast(message, type = 'success') {
                    this.toastMessage = message;
                    this.toastColor = type === 'success' ? 'bg-emerald-500' : 'bg-red-500';
                    this.toastVisible = true;
                    setTimeout(() => {
                        this.toastVisible = false;
                    }, 3000);
                },

                initMap() {
                    const baseUrl = 'https://server.arcgisonline.com/ArcGIS/rest/services/Canvas/World_Dark_Gray_Base/MapServer/tile/{z}/{y}/{x}';
                    const baseStyle = {
                        version: 8,
                        projection: { type: this.isGlobe ? 'globe' : 'mercator' },
                        sources: {
                            base: {
                                type: 'raster',
                                tiles: [baseUrl],
                                tileSize: 256,
                                maxzoom: 16,
                                attribution: 'Tiles &copy; Esri'
                            }
                        },
                        layers: [
                            { id: 'background', type: 'background', paint: { 'background-color': '#050b14' } },
                            { id: 'base', type: 'raster', source: 'base', paint: { 'raster-contrast': 0.08 } }
                        ]
                    };

                    this.map = new maplibregl.Map({
                        container: 'map',
                        style: baseStyle,
                        center: [118.0149, -2.5489],
                        zoom: this.isGlobe ? 2.6 : 4.5,
                        attributionControl: true,
                        maxPitch: 85,
                        maxZoom: 18
                    });
                    // space background feel for globe
                    this.map.getCanvas().style.background = 'radial-gradient(ellipse at center, #0b1b33 0%, #020617 70%, #000 100%)';
                    this.map.addControl(new maplibregl.NavigationControl({ showCompass: true, visualizePitch: true }), 'top-right');
                    this.map.doubleClickZoom.enable();
                    this.map.on('style.load', () => { this._applyProjection(); });

                    this.currentBasemap = { type: 'raster-url', url: baseUrl, name: 'Esri Dark Gray' };
                    this._basemapFallbackUsed = false;

                    this.$watch('sidebarOpen', () => { setTimeout(() => this.map.resize(), 320); });
                    this.$watch('showTable', () => { setTimeout(() => this.map.resize(), 80); });
                    window.addEventListener('map-invalidate', () => this.map.resize());
                    window.addEventListener('resize', () => this.map.resize());

                    this.map.on('click', (e) => {
                        const activeLayers = Object.keys(this.wmsLayers);
                        if (activeLayers.length === 0) return;
                        // Prefer vector feature under cursor (MVT)
                        const queryIds = activeLayers.flatMap(id => (this.wmsLayers[id] && this.wmsLayers[id].layerIds) ? this.wmsLayers[id].layerIds : []).filter(id => this.map.getLayer(id));
                        if (queryIds.length > 0) {
                            const feats = this.map.queryRenderedFeatures(e.point, { layers: queryIds });
                            if (feats && feats.length > 0) {
                                const f = feats[0];
                                const hitLayerId = activeLayers.find(id => (this.wmsLayers[id].layerIds || []).includes(f.layer.id)) || activeLayers[activeLayers.length - 1];
                                const props = { ...(f.properties || {}) };
                                const fid = props.__fid ?? props.gid ?? props.id ?? f.id;
                                this.createPopup(e.lngLat, hitLayerId, props);
                                if (this.activeTableName === hitLayerId && fid != null) {
                                    this._loadFeatureRow(hitLayerId, fid, props);
                                }
                                return;
                            }
                        }
                        // Fallback to server identify
                        this.identifyFeature(e.lngLat, activeLayers[activeLayers.length - 1]);
                    });

                    this.map.on('error', (e) => {
                        const msg = e && e.error && e.error.message ? e.error.message : '';
                        if (/abort|cancel/i.test(msg)) return;
                        console.warn('Map error:', e.error || e);
                        // Fallback: if basemap tiles fail (blocked/CORS/network), switch to OSM once
                        const src = e && e.sourceId ? e.sourceId : '';
                        if (!this._basemapFallbackUsed && src === 'base') {
                            this._basemapFallbackUsed = true;
                            this.showToast('Basemap gagal dimuat, beralih ke OSM.', 'error');
                            this.changeBasemap('https://tile.openstreetmap.org/{z}/{x}/{y}.png');
                        }
                    });

                    window.saveFeatureWfst = (layerId, row, changedCol, newValue) => {
                        this.saveFeatureWfst(layerId, row, changedCol, newValue);
                    };

                    this.$watch('tableSearch', () => {
                        clearTimeout(this.searchTimeout);
                        this.searchTimeout = setTimeout(() => {
                            this.tablePage = 1;
                            if (!this.isFilteredByMap) this.fetchTableData();
                        }, 500);
                    });

                    this.$watch('tablePage', (newVal, oldVal) => {
                        if (newVal !== oldVal && !this.isFilteredByMap) {
                            this.fetchTableData();
                        }
                    });
                },

                _whenStyleReady(cb) {
                    if (!this.map) return;
                    if (this.map.isStyleLoaded() && this.map.loaded()) { cb(); return; }
                    let done = false;
                    const once = () => { if (done) return; done = true; cb(); };
                    this.map.once('style.load', once);
                    this.map.once('idle', once);
                },
                _layerName(id) { return String(id || '').split(':').pop(); },
                _layerColor(id) { return layerColor(id); },
                _buildMvtTileUrl(layerId, cqlFilter) {
                    const name = this._layerName(layerId);
                    const base = window.location.origin + `/tiles/${encodeURIComponent(name)}/{z}/{x}/{y}.pbf`;
                    const params = new URLSearchParams();
                    if (cqlFilter && String(cqlFilter).trim() !== '') params.set('cql_filter', String(cqlFilter).trim());
                    const qs = params.toString();
                    return qs ? (base + '?' + qs) : base;
                },

                _addMvtLayer(layer) {
                    // MVT vector layer (PostGIS)
                    if (!this.map || !layer || !layer.id) return;
                    const add = () => {
                        try {
                            const sourceId = 'mvt-src-' + layer.id;
                            const pointId = 'mvt-pt-' + layer.id;
                            const lineId = 'mvt-ln-' + layer.id;
                            const fillId = 'mvt-fl-' + layer.id;
                            const layerIds = [fillId, lineId, pointId];
                            const beforeId = this.map.getLayer('highlight-line') ? 'highlight-line' : (this.map.getLayer('highlight-fill') ? 'highlight-fill' : undefined);
                            const sourceLayer = this._layerName(layer.id);
                            const url = this._buildMvtTileUrl(layer.id, layer.cql_filter);
                            const color = this._layerColor(layer.id);
                            const opacity = (layer.opacity ?? 100) / 100;

                            layerIds.forEach(id => { if (this.map.getLayer(id)) this.map.removeLayer(id); });
                            if (this.map.getSource(sourceId)) this.map.removeSource(sourceId);

                            this.map.addSource(sourceId, { type: 'vector', tiles: [url], minzoom: 0, maxzoom: 14, promoteId: '__fid' });
                            this.map.addLayer({ id: fillId, type: 'fill', source: sourceId, 'source-layer': sourceLayer, filter: ['any', ['==', ['geometry-type'], 'Polygon'], ['==', ['geometry-type'], 'MultiPolygon']], paint: { 'fill-color': color, 'fill-opacity': Math.max(0.05, opacity * 0.25) } }, beforeId);
                            this.map.addLayer({ id: lineId, type: 'line', source: sourceId, 'source-layer': sourceLayer, filter: ['any', ['==', ['geometry-type'], 'LineString'], ['==', ['geometry-type'], 'MultiLineString'], ['==', ['geometry-type'], 'Polygon'], ['==', ['geometry-type'], 'MultiPolygon']], paint: { 'line-color': color, 'line-width': ['interpolate', ['linear'], ['zoom'], 5, 1, 12, 2, 18, 4], 'line-opacity': opacity } }, beforeId);
                            this.map.addLayer({ id: pointId, type: 'circle', source: sourceId, 'source-layer': sourceLayer, filter: ['any', ['==', ['geometry-type'], 'Point'], ['==', ['geometry-type'], 'MultiPoint']], paint: { 'circle-radius': ['interpolate', ['linear'], ['zoom'], 5, 3, 12, 5, 18, 8], 'circle-color': color, 'circle-stroke-color': '#0f172a', 'circle-stroke-width': 1.2, 'circle-opacity': opacity, 'circle-stroke-opacity': opacity } });

                            this.wmsLayers[layer.id] = { sourceId, layerIds, layerId: lineId, opacity: layer.opacity ?? 100, cql_filter: layer.cql_filter || '', sourceLayer };
                        } catch (e) {
                            console.error('addMvtLayer failed', layer.id, e);
                            this.showToast('Gagal menampilkan layer: ' + (e && e.message ? e.message : e), 'error');
                        }
                    };
                    // prevent stale queued add after toggle off/on
                    this.pendingLayerOps = this.pendingLayerOps || {};
                    this.pendingLayerOps[layer.id] = (this.pendingLayerOps[layer.id] || 0) + 1;
                    const token = this.pendingLayerOps[layer.id];
                    this._whenStyleReady(() => {
                        if ((this.pendingLayerOps[layer.id] || 0) !== token) return;
                        add();
                    });
                },

                _removeWmsLayer(id) {
                    this.pendingLayerOps = this.pendingLayerOps || {};
                    this.pendingLayerOps[id] = (this.pendingLayerOps[id] || 0) + 1; // invalidate queued add
                    const rec = this.wmsLayers[id];
                    if (this.map) {
                        const ids = rec ? (rec.layerIds || [rec.layerId]) : [`mvt-fl-${id}`, `mvt-ln-${id}`, `mvt-pt-${id}`];
                        ids.forEach(lid => { if (lid && this.map.getLayer(lid)) this.map.removeLayer(lid); });
                        const srcId = rec ? rec.sourceId : `mvt-src-${id}`;
                        if (srcId && this.map.getSource(srcId)) this.map.removeSource(srcId);
                    }
                    if (rec) delete this.wmsLayers[id];
                },

                _ensureHighlightLayers() {
                    if (!this.map || !this.map.isStyleLoaded()) return false;
                    if (!this.map.getSource('highlight-src')) {
                        this.map.addSource('highlight-src', { type: 'geojson', data: { type: 'FeatureCollection', features: [] } });
                        this.map.addLayer({ id: 'highlight-fill', type: 'fill', source: 'highlight-src', filter: ['any', ['==', ['geometry-type'], 'Polygon'], ['==', ['geometry-type'], 'MultiPolygon']], paint: { 'fill-color': '#fbbf24', 'fill-opacity': 0.35 } });
                        this.map.addLayer({ id: 'highlight-line', type: 'line', source: 'highlight-src', paint: { 'line-color': '#f59e0b', 'line-width': 3, 'line-dasharray': [2, 2] } });
                        this.map.addLayer({ id: 'highlight-point', type: 'circle', source: 'highlight-src', filter: ['any', ['==', ['geometry-type'], 'Point'], ['==', ['geometry-type'], 'MultiPoint']], paint: { 'circle-radius': 8, 'circle-color': '#fbbf24', 'circle-stroke-color': '#f59e0b', 'circle-stroke-width': 3, 'circle-opacity': 0.6 } });
                    }
                    ['highlight-fill','highlight-line','highlight-point'].forEach(id => {
                        if (this.map.getLayer(id)) this.map.moveLayer(id);
                    });
                    return true;
                },

                toggle3D() {
                    this.is3D = !this.is3D;
                    if (this.is3D) {
                        if (!this.isGlobe) this._ensureTerrain();
                        this.map.easeTo({ pitch: 60, bearing: -20, duration: 800 });
                        this._applySky();
                    } else {
                        if (!this.isGlobe) this.map.setTerrain(null);
                        this._removeSky();
                        this.map.easeTo({ pitch: 0, bearing: 0, duration: 800 });
                    }
                },

                toggleGlobe() {
                    this.isGlobe = !this.isGlobe;
                    if (this.isGlobe) {
                        // Terrain + globe (vertical-perspective) crashes in some MapLibre builds; keep globe stable.
                        this.map.setTerrain(null);
                        this.map.setProjection({ type: 'globe' });
                        this._applySky(true);
                    } else {
                        this.map.setProjection({ type: 'mercator' });
                        this._removeSky();
                        if (this.is3D) {
                            this._ensureTerrain();
                            this.map.easeTo({ pitch: 60, duration: 600 });
                        } else {
                            this.map.setTerrain(null);
                        }
                    }
                },

                _ensureTerrain() {
                    try {
                        if (!this.map.getSource('terrain-dem')) {
                            this.map.addSource('terrain-dem', {
                                type: 'raster-dem',
                                tiles: ['https://s3.amazonaws.com/elevation-tiles-prod/terrarium/{z}/{x}/{y}.png'],
                                tileSize: 256,
                                encoding: 'terrarium',
                                maxzoom: 15,
                                attribution: 'Elevation: AWS Terrain Tiles'
                            });
                        }
                        this.map.setTerrain({ source: 'terrain-dem', exaggeration: 1.2 });
                    } catch (e) { console.warn('Terrain unavailable:', e); }
                },

                _applySky(globe = false) {
                    try {
                        this.map.setSky({
                            'sky-color': globe ? '#8ec5eb' : '#9dc8f0',
                            'horizon-color': '#e8f4ff',
                            'fog-color': '#dbeafe',
                            'sky-horizon-blend': 0.5,
                            'horizon-fog-blend': 0.5,
                            'fog-ground-blend': 0.2
                        });
                    } catch (e) { /* setSky not supported in this context */ }
                },

                _removeSky() {
                    try { this.map.setSky(undefined); } catch (e) { /* ignore */ }
                },

                _applyProjection() {
                    if (!this.map) return;
                    try {
                        if (this.isGlobe) {
                            this.map.setTerrain(null);
                            this.map.setProjection({ type: 'globe' });
                            this._applySky(true);
                        } else {
                            this.map.setProjection({ type: 'mercator' });
                            if (this.is3D) { this._ensureTerrain(); this.map.setPitch(60); this._applySky(); }
                        }
                    } catch (e) { console.warn('Projection/terrain apply failed:', e); }
                },

                resetView() {
                    this.map.flyTo({ center: [118.0149, -2.5489], zoom: 4.5, duration: 1000 });
                    this.clearHighlight();
                },

                exportPng() {
                    this.showToast('Menyiapkan export PNG...', 'success');
                    try {
                        const canvas = this.map.getCanvas();
                        const out = document.createElement('canvas');
                        out.width = canvas.width;
                        out.height = canvas.height;
                        const ctx = out.getContext('2d');
                        ctx.drawImage(canvas, 0, 0);

                        const pad = 14;
                        const title = 'GEODIN GIS';
                        const time = new Date().toLocaleString('id-ID');
                        const center = this.map.getCenter();
                        const meta = `Center: ${center.lat.toFixed(5)}, ${center.lng.toFixed(5)} | Zoom: ${this.map.getZoom().toFixed(2)} | ${time}`;
                        ctx.fillStyle = 'rgba(15,23,42,0.75)';
                        ctx.fillRect(0, 0, out.width, 44);
                        ctx.fillStyle = '#ffffff';
                        ctx.font = 'bold 16px Arial';
                        ctx.fillText(title, pad, 18);
                        ctx.font = '11px Arial';
                        ctx.fillText(meta, pad, 36);

                        const active = Object.keys(this.wmsLayers);
                        if (active.length > 0) {
                            const legendItems = active.map(n => n.split(':').pop());
                            const boxH = 22 + legendItems.length * 16;
                            const boxY = out.height - boxH - 10;
                            ctx.fillStyle = 'rgba(255,255,255,0.9)';
                            ctx.fillRect(10, boxY, 260, boxH);
                            ctx.strokeStyle = '#cbd5e1';
                            ctx.strokeRect(10, boxY, 260, boxH);
                            ctx.fillStyle = '#0f172a';
                            ctx.font = 'bold 11px Arial';
                            ctx.fillText('Active Layers', 18, boxY + 14);
                            ctx.font = '10px Arial';
                            legendItems.slice(0, 12).forEach((name, i) => {
                                ctx.fillStyle = '#2563eb';
                                ctx.fillRect(18, boxY + 24 + i * 16 - 8, 8, 8);
                                ctx.fillStyle = '#334155';
                                ctx.fillText(String(name).slice(0, 34), 32, boxY + 24 + i * 16);
                            });
                        }

                        out.toBlob((blob) => {
                            if (!blob) { this.showToast('Gagal export PNG', 'error'); return; }
                            const a = document.createElement('a');
                            a.href = URL.createObjectURL(blob);
                            a.download = `geodin_map_${Date.now()}.png`;
                            a.click();
                            URL.revokeObjectURL(a.href);
                            this.showToast('PNG berhasil diexport', 'success');
                        });
                    } catch (e) {
                        console.error(e);
                        this.showToast('Gagal export PNG (CORS/canvas).', 'error');
                    }
                },

                clearHighlight() {
                    this._pendingHighlight = null;
                    if (this.map && this.map.getSource('highlight-src')) {
                        this.map.getSource('highlight-src').setData({ type: 'FeatureCollection', features: [] });
                    }
                },

                highlightGeometry(geometry) {
                    if (!geometry || !this.map) return;
                    this._pendingHighlight = geometry;
                    const apply = () => {
                        if (!this._ensureHighlightLayers()) return false;
                        const g = this._pendingHighlight;
                        if (!g) return true;
                        const feature = g.type === 'Feature' ? g : { type: 'Feature', properties: {}, geometry: g };
                        const src = this.map.getSource('highlight-src');
                        if (!src) return false;
                        src.setData({ type: 'FeatureCollection', features: [feature] });
                        ['highlight-fill','highlight-line','highlight-point'].forEach(id => {
                            if (this.map.getLayer(id)) this.map.moveLayer(id);
                        });
                        return true;
                    };
                    if (apply()) return;
                    this.map.once('idle', () => apply());
                },

                nearestLatLngOnGeometry(geometry, target = null) {
                    const focus = target ? { lng: target.lng, lat: target.lat } : this.map.getCenter();
                    let best = null;
                    let bestDist = Infinity;

                    const consider = (lng, lat) => {
                        if (!Number.isFinite(lng) || !Number.isFinite(lat)) return;
                        const d = Math.hypot(lng - focus.lng, lat - focus.lat);
                        if (d < bestDist) { bestDist = d; best = { lng, lat }; }
                    };

                    const walk = (coords) => {
                        if (!Array.isArray(coords) || coords.length === 0) return;
                        if (typeof coords[0] === 'number') { consider(coords[0], coords[1]); return; }
                        coords.forEach(walk);
                    };

                    if (geometry) {
                        if (geometry.coordinates) walk(geometry.coordinates);
                        if (Array.isArray(geometry.geometries)) geometry.geometries.forEach(g => g && walk(g.coordinates));
                    }
                    return best;
                },

                async zoomToLayer(layer) {
                    try {
                        this.showToast(`Mengambil extent ${layer.title || layer.name}...`, 'success');
                        const url = `{{ route('map.api.layer-bounds') }}?layer=${encodeURIComponent(layer.id)}`;
                        const res = await fetch(url, { headers: { 'Accept': 'application/json' } });

                        if (res.status === 401) { this.showToast('Silakan login untuk mengakses fitur ini.', 'error'); return; }
                        if (!res.ok) { this.showToast('Gagal mengambil extent layer.', 'error'); return; }

                        const data = await res.json();
                        if (data.bbox) {
                            const bounds = [[data.bbox.minx, data.bbox.miny], [data.bbox.maxx, data.bbox.maxy]];
                            this.map.fitBounds(bounds, { padding: 50, maxZoom: 18, duration: 1000 });
                            this.showToast(`Zoom ke ${layer.title || layer.name}`, 'success');
                        } else {
                            this.showToast('Bounding box layer tidak tersedia.', 'error');
                        }
                    } catch (e) {
                        console.error('zoomToLayer error:', e);
                        this.showToast('Gagal mengambil extent layer.', 'error');
                    }
                },

                changeBasemap(url) {
                    let tile = (url || '').replace('{s}', 'a').replace('{r}', '');
                    this.currentBasemap = { type: 'raster-url', url: tile };
                    this._basemapFallbackUsed = /openstreetmap\.org/i.test(tile) ? true : false;

                    const base = this.map.getSource('base');
                    if (base && typeof base.setTiles === 'function') {
                        // Keep style/sources/layers intact so active WMS layers never disappear.
                        base.setTiles([tile]);
                        const isDark = /dark_all|dark-matter|Dark_Gray/i.test(tile);
                        try { this.map.setPaintProperty('background', 'background-color', isDark ? '#050b14' : '#dbeafe'); } catch (e) {}
                        try { this.map.setPaintProperty('base', 'raster-saturation', isDark ? -0.15 : 0); } catch (e) {}
                        try { this.map.setPaintProperty('base', 'raster-contrast', isDark ? 0.1 : 0); } catch (e) {}
                        return;
                    }

                    // Fallback (should not happen): rebuild style and re-add active WMS layers.
                    const makeRasterStyle = (tilesUrl) => {
                        const isDark = /dark_all|dark-matter|Dark_Gray/i.test(tilesUrl);
                        return {
                            version: 8,
                            projection: { type: this.isGlobe ? 'globe' : 'mercator' },
                            sources: { base: { type: 'raster', tiles: [tilesUrl], tileSize: 256, maxzoom: 16 } },
                            layers: [
                                { id: 'background', type: 'background', paint: { 'background-color': isDark ? '#050b14' : '#dbeafe' } },
                                { id: 'base', type: 'raster', source: 'base', paint: isDark ? { 'raster-saturation': -0.15, 'raster-contrast': 0.1 } : {} }
                            ]
                        };
                    };
                    const saved = Object.keys(this.wmsLayers).map(id => ({
                        id, checked: true, opacity: this.wmsLayers[id].opacity, cql_filter: this.cqlFilters[id] || this.wmsLayers[id].cql_filter || ''
                    }));
                    const readd = () => {
                        this._applyProjection();
                        this._ensureHighlightLayers();
                        this.wmsLayers = {};
                        saved.forEach(l => {
                            this.cqlFilters[l.id] = l.cql_filter || '';
                            this._addMvtLayer(l);
                        });
                        if (this.isGlobe) this._applySky(true); else if (this.is3D) this._applySky(false);
                    };
                    let done = false;
                    const once = () => { if (done) return; done = true; readd(); };
                    this.map.once('style.load', once);
                    this.map.once('idle', once);
                    this.map.setStyle(makeRasterStyle(tile));
                },

                updateLayer(layer) {
                    if (this.cqlFilters[layer.id] === undefined && layer.cql_filter) {
                        this.cqlFilters[layer.id] = String(layer.cql_filter).trim();
                    }
                    if (this.wmsLayers[layer.id]) {
                        this._removeWmsLayer(layer.id);
                    }
                    if (layer.checked) {
                        this._addMvtLayer({ ...layer, cql_filter: this.cqlFilters[layer.id] || layer.cql_filter || '' });
                        if (this.activeTableName !== layer.id && this.showTable) {
                            this.openAttributeTable(layer);
                        }
                    } else {
                        if (this.activeTableName === layer.id) {
                            this.clearHighlight();
                            if (this.activePopup) { try { this.activePopup.remove(); } catch (e) {} this.activePopup = null; }
                        }
                    }
                },

                applyCqlFilter(layerData) {
                    const filterValue = layerData.cql_filter ? String(layerData.cql_filter).trim() : '';
                    this.cqlFilters[layerData.id] = filterValue;
                    if (this.wmsLayers[layerData.id]) {
                        this._removeWmsLayer(layerData.id);
                        this._addMvtLayer({ ...layerData, cql_filter: filterValue });
                    }
                    this.showToast(filterValue !== '' ? 'Filter aktif' : 'Filter dihapus', 'success');

                    if (this.showTable && this.activeTableName === layerData.id) {
                        this.tablePage = 1;
                        this.fetchTableData();
                    }
                },

                async openAttributeTable(layer) {
                    this.activeTableName = layer.id;
                    this.tablePage = 1;
                    this.tableSearch = '';
                    this.activeRowId = null;
                    this.isFilteredByMap = false;
                    this.showTable = true;
                    await this.fetchTableData();
                },

                async fetchTableData() {
                    this.isLoading = true;
                    try {
                        let cqlParam = '';
                        const activeLayer = this.wmsLayers[this.activeTableName];
                        const storedCql = this.cqlFilters[this.activeTableName];
                        if (storedCql !== undefined) {
                            cqlParam = storedCql || '';
                        } else if (activeLayer && activeLayer.cql_filter) {
                            cqlParam = activeLayer.cql_filter;
                        }

                        const encodedCql = cqlParam ? encodeURIComponent(cqlParam) : '';
                        const url =
                            `{{ route('map.api.table') }}?layer=${this.activeTableName}&page=${this.tablePage}&search=${this.tableSearch}&cql_filter=${encodedCql}`;

                        const res = await fetch(url, { headers: { 'Accept': 'application/json' } });

                        if (res.status === 401) {
                            this.showTable = false;
                            this.showToast('Silakan login untuk mengakses data ini.', 'error');
                            return;
                        }

                        const data = await res.json();

                        if (data && data.items) {
                            const layerNameClean = this.activeTableName.split(':').pop();
                            this.tableData = data.items.map((row, i) => ({
                                ...row,
                                _fid: `${layerNameClean}.${row.gid || row.id}`,
                                _rowId: 'row-' + i
                            }));

                            this.totalData = data.total;
                            this.lastPage = data.lastPage;

                            if (this.tableData.length > 0) {
                                this.tableColumns = Object.keys(this.tableData[0])
                                    .filter(k => !['_rowid', '_fid', 'geometry', 'geom', 'shape',
                                        'lat', 'lng', 'id', 'gid', 'fid', 'objectid'
                                    ].includes(k.toLowerCase()))
                                    .map(k => ({ name: k, visible: true }));
                            }
                        }
                    } catch (e) {
                        this.showToast('Gagal memuat data.', 'error');
                    } finally {
                        this.isLoading = false;
                    }
                },

                async _loadFeatureRow(layerId, clickedId, fallbackProps = null) {
                    try {
                        this.isLoading = true;
                        const featureUrl = `{{ route('map.api.feature') }}?layer=${layerId}&id=${clickedId}`;
                        const fRes = await fetch(featureUrl, { headers: { 'Accept': 'application/json' } });
                        if (fRes.status === 401) { this.showToast('Silakan login untuk mengakses data ini.', 'error'); this.isLoading = false; return; }
                        const rowData = await fRes.json();
                        const source = rowData && typeof rowData === 'object' ? rowData : (fallbackProps || null);
                        if (source) {
                            const layerNameClean = layerId.split(':').pop();
                            const processedRow = { ...source, _fid: `${layerNameClean}.${source.gid || source.id || clickedId}`, _rowId: 'row-0' };
                            this.tableData = [processedRow];
                            this.activeRowId = processedRow._rowId;
                            this.totalData = 1;
                            this.lastPage = 1;
                            this.tablePage = 1;
                            this.isFilteredByMap = true;
                            this.showTable = true;
                        }
                        this.isLoading = false;
                    } catch (e) {
                        this.isLoading = false;
                        console.error(e);
                    }
                },

                async identifyFeature(lngLat, layerId) {
                    // Fallback identify: query DB-backed feature by point
                    try {
                        const url = `{{ route('map.api.identify') }}?layer=${encodeURIComponent(layerId)}&lng=${lngLat.lng}&lat=${lngLat.lat}`;
                        const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
                        if (res.status === 401) { this.showToast('Silakan login untuk mengakses data ini.', 'error'); return; }
                        const data = await res.json();
                        if (!data.features || data.features.length === 0) return;
                        const feature = data.features[0];
                        this.createPopup(lngLat, layerId, feature.properties || {});
                        const clickedId = this.normalizeFeatureId(feature.id) || (feature.properties && (feature.properties.__fid || feature.properties.gid || feature.properties.id));
                        if (this.activeTableName === layerId && clickedId != null) {
                            this._loadFeatureRow(layerId, clickedId, feature.properties || {});
                        }
                    } catch (e) {
                        console.error(e);
                    }
                },

                async saveFeatureWfst(layerId, row, changedCol, newValue) {
                    const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
                    try {
                        const res = await fetch("{{ route('map.proxy.update') }}", {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
                            body: JSON.stringify({ layerId: layerId, featureId: row._fid, column: changedCol, value: String(newValue) })
                        });

                        if (res.status === 401) { this.showToast('Silakan login untuk mengedit data.', 'error'); return; }
                        if (res.status === 403) { this.showToast('Akses ditolak. Hanya Admin yang dapat mengedit data.', 'error'); return; }

                        if (res.ok) {
                            this.refreshWms(layerId);
                            this.showToast('Data diperbarui!', 'success');
                        } else {
                            this.showToast('Gagal menyimpan. Coba lagi.', 'error');
                        }
                    } catch (err) {
                        this.showToast('Gagal menyimpan perubahan!', 'error');
                    }
                },

                refreshWms(layerId) {
                    const rec = this.wmsLayers[layerId];
                    if (!rec) return;
                    const layer = { id: layerId, opacity: rec.opacity, cql_filter: rec.cql_filter, checked: true };
                    this._removeWmsLayer(layerId);
                    this._addMvtLayer(layer);
                },

                createPopup(lngLat, title, properties) {
                    const getGoogleDriveImageUrl = (val) => {
                        if (!val || typeof val !== 'string') return null;
                        const str = val.trim();
                        const fileMatch = str.match(/drive\.google\.com\/file\/d\/([a-zA-Z0-9_-]+)/);
                        if (fileMatch) return `https://lh3.googleusercontent.com/d/${fileMatch[1]}`;
                        const openMatch = str.match(/drive\.google\.com\/open\?id=([a-zA-Z0-9_-]+)/);
                        if (openMatch) return `https://lh3.googleusercontent.com/d/${openMatch[1]}`;
                        const ucMatch = str.match(/(?:docs|drive)\.google\.com\/uc\?.*id=([a-zA-Z0-9_-]+)/);
                        if (ucMatch) return `https://lh3.googleusercontent.com/d/${ucMatch[1]}`;
                        if (str.includes('lh3.googleusercontent.com/d/')) return str;
                        return null;
                    };

                    let content = `<div style="min-width:200px;max-width:300px;"><b class="text-blue-600 uppercase text-[11px]">${title}</b><hr class="my-1.5"><div class="popup-scroll-container custom-scrollbar">`;
                    Object.entries(properties).forEach(([k, v]) => {
                        if (!['geometry', '_rowid', 'bbox', '_fid', '_normalizedid', 'id', 'gid', 'fid', 'objectid', 'lat', 'lng'].includes(k.toLowerCase())) {
                            const imgUrl = getGoogleDriveImageUrl(v);
                            if (imgUrl) {
                                content += `<div class="popup-item">
                                    <span class="popup-label">${k}</span>
                                    <img src="${imgUrl}" alt="${k}"
                                        style="width:100%;max-height:180px;object-fit:cover;border-radius:6px;margin-top:4px;cursor:pointer;border:1px solid #e2e8f0;transition:opacity 0.2s;"
                                        onmouseover="this.style.opacity='0.8'" onmouseout="this.style.opacity='1'"
                                        onclick="openImagePreview('${imgUrl}')"
                                        onerror="this.style.display='none';this.nextElementSibling.style.display='block';">
                                    <a href="${v}" target="_blank" style="display:none;font-size:11px;color:#3b82f6;word-break:break-all;">Lihat Gambar</a>
                                </div>`;
                            } else {
                                content += `<div class="popup-item"><span class="popup-label">${k}</span><span class="popup-value">${v ?? '-'}</span></div>`;
                            }
                        }
                    });
                    content += `</div></div>`;

                    if (this.activePopup) { try { this.activePopup.remove(); } catch(e){} }
                    const popup = new maplibregl.Popup({ closeButton: true, maxWidth: '320px', className: 'custom-geo-popup' })
                        .setLngLat([lngLat.lng, lngLat.lat])
                        .setHTML(content)
                        .addTo(this.map);
                    this.activePopup = popup;
                },

                resetTable() {
                    this.tableSearch = '';
                    this.tablePage = 1;
                    this.activeRowId = null;
                    this.isFilteredByMap = false;
                    this.fetchTableData();
                },

                exportTableData(format) {
                    if (!this.activeTableName) return;
                    this.showToast(`Menyiapkan file ${format.toUpperCase()}...`, 'success');
                    const routeName = format === 'geojson' ? '{{ route('map.api.export-geojson') }}' : '{{ route('map.api.export') }}';
                    const activeLayer = this.wmsLayers[this.activeTableName];
                    const cqlValue = (this.cqlFilters[this.activeTableName] !== undefined)
                        ? this.cqlFilters[this.activeTableName]
                        : (activeLayer?.cql_filter || '');
                    const cqlParam = cqlValue ? '&cql_filter=' + encodeURIComponent(cqlValue) : '';
                    window.location.href = `${routeName}?layer=${this.activeTableName}&search=${this.tableSearch}${cqlParam}`;
                },

                async selectFeature(row) {
                    this.activeRowId = row._rowId;
                    if (!row._fid) return;

                    const flyAndPopup = (lngLat, bounds = null) => {
                        const openPopupAfterMove = () => {
                            this.map.off('moveend', openPopupAfterMove);
                            if (this.pendingPopupHandler === openPopupAfterMove) this.pendingPopupHandler = null;
                            this.createPopup(lngLat, this.activeTableName, row);
                        };

                        if (this.pendingPopupHandler) { this.map.off('moveend', this.pendingPopupHandler); this.pendingPopupHandler = null; }
                        this.pendingPopupHandler = openPopupAfterMove;
                        this.map.on('moveend', openPopupAfterMove);
                        setTimeout(() => { if (this.pendingPopupHandler === openPopupAfterMove) openPopupAfterMove(); }, 1600);

                        if (bounds) {
                            this.map.fitBounds(bounds, { padding: 50, maxZoom: 15, duration: 1000 });
                        } else {
                            this.map.flyTo({ center: [lngLat.lng, lngLat.lat], zoom: 15, duration: 1000 });
                        }
                    };

                    const url = `{{ route('map.api.get-feature') }}?layer=${this.activeTableName}&featureId=${row._fid}`;

                    try {
                        const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
                        if (res.status === 401) { this.showToast('Silakan login untuk mengakses data ini.', 'error'); return; }
                        const data = await res.json();
                        let popupShown = false;

                        if (data?.features?.length > 0) {
                            const feature = data.features[0];
                            if (feature.geometry) {
                                this.highlightGeometry(feature.geometry);
                                const bounds = this._geojsonBounds({ type: 'FeatureCollection', features: [feature] });
                                const center = bounds ? { lng: (bounds[0][0] + bounds[1][0]) / 2, lat: (bounds[0][1] + bounds[1][1]) / 2 } : null;
                                const anchor = this.nearestLatLngOnGeometry(feature.geometry, center) || center;
                                if (anchor) { flyAndPopup(anchor, bounds); popupShown = true; }
                            }
                        }

                        if (!popupShown && row.lat && row.lng) {
                            const fallbackLatLng = { lng: parseFloat(row.lng), lat: parseFloat(row.lat) };
                            this.highlightGeometry({ type: 'Point', coordinates: [fallbackLatLng.lng, fallbackLatLng.lat] });
                            flyAndPopup(fallbackLatLng);
                            popupShown = true;
                        }

                        if (!popupShown) this.showToast('Lokasi fitur tidak ditemukan.', 'error');
                    } catch (e) {
                        console.error('selectFeature error:', e);
                        if (row.lat && row.lng) {
                            const fallbackLatLng = { lng: parseFloat(row.lng), lat: parseFloat(row.lat) };
                            this.highlightGeometry({ type: 'Point', coordinates: [fallbackLatLng.lng, fallbackLatLng.lat] });
                            flyAndPopup(fallbackLatLng);
                        } else {
                            this.showToast('Gagal memuat lokasi.', 'error');
                        }
                    }
                }            }));
        });
    </script>
</body>

</html>









