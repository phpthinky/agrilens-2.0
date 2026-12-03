@php
    $polygon = old('polygon_coordinates')
        ? (json_decode(old('polygon_coordinates'), true) ?: [])
        : ($farm?->polygon_coordinates ?? []);
@endphp

<div class="row g-3">
    <!-- Left Column: Basic Details -->
    <div class="col-lg-5">
        <div class="mb-3">
            <label class="form-label">Farmer *</label>
            <select name="farmer_id" class="form-select @error('farmer_id') is-invalid @enderror" required>
                <option value="">Select farmer</option>
                @foreach($farmers as $f)
                    <option value="{{ $f->id }}" data-last-name="{{ $f->last_name }}"
                        {{ (string) old('farmer_id', $farm?->farmer_id ?? $selectedFarmer?->id) === (string) $f->id ? 'selected' : '' }}>
                        {{ $f->full_name }} ({{ $f->barangay?->name }})
                    </option>
                @endforeach
            </select>
            @error('farmer_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>

        <div class="mb-3">
            <label class="form-label">Farm Name *</label>
            <input type="text" name="farm_name" class="form-control @error('farm_name') is-invalid @enderror"
                   value="{{ old('farm_name', $farm?->farm_name) }}" required maxlength="255" autocomplete="off">
            @error('farm_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
            <div id="farmNameTaken" class="text-danger small mt-1 d-none"></div>
            <div class="form-text">
                Each farm needs its own name. If a farmer has more than one farm, give each a letter:
                <em>Arizala Farm A</em>, <em>Arizala Farm B</em>, <em>Arizala Farm C</em>.
                <span id="farmNameSuggest" class="d-none">
                    Suggested: <a href="#" id="farmNameUse" class="fw-semibold"></a>
                </span>
            </div>
        </div>
        <script>
        (function () {
            const taken = new Set(@json(($takenNames ?? collect())->values()).map(n => n.trim().replace(/\s+/g, ' ').toLowerCase()));
            const input = document.querySelector('[name=farm_name]');
            const farmer = document.querySelector('[name=farmer_id]');
            const warn = document.getElementById('farmNameTaken');
            const box = document.getElementById('farmNameSuggest');
            const use = document.getElementById('farmNameUse');
            const serverError = input.classList.contains('is-invalid');
            let touched = false;
            const clean = v => v.trim().replace(/\s+/g, ' ');
            const isTaken = v => taken.has(clean(v).toLowerCase());

            // Same rule as Farm::suggestName(): drop a trailing letter/number, then the first free A..Z.
            function suggest(v) {
                let base = clean(v).replace(/\s+([A-Za-z]|\d+)$/, '') || clean(v);
                if (!base) {
                    const opt = farmer.selectedOptions[0];
                    const last = opt && opt.dataset.lastName ? opt.dataset.lastName.trim() : '';
                    if (!last) return '';
                    base = last + ' Farm';
                }
                for (let i = 0; i < 26; i++) {
                    const name = base + ' ' + String.fromCharCode(65 + i);
                    if (!isTaken(name)) return name;
                }
                for (let n = 27; ; n++) if (!isTaken(base + ' ' + n)) return base + ' ' + n;
            }

            function refresh() {
                const v = clean(input.value);
                const dup = v !== '' && isTaken(v);
                warn.textContent = dup ? 'This farm name is already used. Add a letter or number so each farm is different.' : '';
                warn.classList.toggle('d-none', !dup);
                input.classList.toggle('is-invalid', dup || (serverError && !touched));
                const s = (v === '' || dup) ? suggest(v) : '';
                use.textContent = s;
                box.classList.toggle('d-none', !s);
            }

            use.addEventListener('click', function (e) { e.preventDefault(); input.value = use.textContent; touched = true; refresh(); input.focus(); });
            input.addEventListener('input', function () { touched = true; refresh(); });
            farmer.addEventListener('change', refresh);
            refresh();
        })();
        </script>

        <div class="mb-3">
            <label class="form-label">Farm Address</label>
            <textarea name="farm_address" class="form-control" rows="2">{{ old('farm_address', $farm?->farm_address) }}</textarea>
        </div>

        <div class="mb-3">
            <label class="form-label">Location Barangay *</label>
            <select name="location_barangay_id" class="form-select @error('location_barangay_id') is-invalid @enderror" required>
                <option value="">Select barangay</option>
                @foreach($barangays as $b)
                    <option value="{{ $b->id }}" {{ (string) old('location_barangay_id', $farm?->location_barangay_id) === (string) $b->id ? 'selected' : '' }}>{{ $b->name }}</option>
                @endforeach
            </select>
            @error('location_barangay_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>

        <div class="row">
            <div class="col-md-6 mb-3">
                <label class="form-label">Farm Type *</label>
                <select name="farm_type" class="form-select" required>
                    @foreach(['Riceland','Cornland','Vegetable Farm','Fruit Orchard','Coconut Farm','Mixed Crops','Pasture Land','Fish Pond','Other'] as $t)
                        <option value="{{ $t }}" {{ old('farm_type', $farm?->farm_type ?? 'Mixed Crops') === $t ? 'selected' : '' }}>{{ $t }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-6 mb-3">
                <label class="form-label">Land Tenure</label>
                <select name="land_tenure" class="form-select">
                    @foreach(['Owned','Rented','Shared/Partnership','Caretaker','Government Land','Other'] as $t)
                        <option value="{{ $t }}" {{ old('land_tenure', $farm?->land_tenure ?? 'Owned') === $t ? 'selected' : '' }}>{{ $t }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div class="row">
            <div class="col-md-6 mb-3">
                <label class="form-label">Irrigation</label>
                <select name="irrigation_type" class="form-select">
                    @foreach(['Rainfed','Irrigated','Partially Irrigated','Not Applicable'] as $t)
                        <option value="{{ $t }}" {{ old('irrigation_type', $farm?->irrigation_type ?? 'Rainfed') === $t ? 'selected' : '' }}>{{ $t }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-6 mb-3">
                <label class="form-label">Slope</label>
                <select name="slope_category" class="form-select">
                    <option value="">Not specified</option>
                    @foreach(['Flat (0-3%)','Gently Rolling (3-8%)','Rolling (8-15%)','Moderately Steep (15-25%)','Steep (25-35%)','Very Steep (>35%)'] as $t)
                        <option value="{{ $t }}" {{ old('slope_category', $farm?->slope_category) === $t ? 'selected' : '' }}>{{ $t }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div class="row">
            <div class="col-md-6 mb-3">
                <label class="form-label">Registered Farm Size (hectares)</label>
                <input type="number" step="0.0001" min="0.0001" name="area_hectares" id="area_hectares" class="form-control"
                       value="{{ old('area_hectares', $farm?->area_hectares) }}">
                <div class="form-text">Size declared by the farmer (title, tax declaration). The map does not change it.</div>
            </div>
            <div class="col-md-6 mb-3">
                <label class="form-label">Established Year</label>
                <input type="number" name="established_year" class="form-control" min="1900" max="{{ date('Y') }}"
                       value="{{ old('established_year', $farm?->established_year) }}">
            </div>
        </div>

        <div class="mb-3 p-2 bg-light border rounded small">
            <div class="d-flex justify-content-between"><span>Registered size</span><strong id="cmpRegistered">—</strong></div>
            <div class="d-flex justify-content-between"><span>Map-calculated size (GPS boundary)</span><strong id="cmpMapped">—</strong></div>
            <div class="d-flex justify-content-between"><span>Difference</span><strong id="cmpDiff" class="text-muted">—</strong></div>
        </div>

        <div class="mb-3">
            <label class="form-label">Current Crops</label>
            <input type="text" name="current_crops" class="form-control" value="{{ old('current_crops', $farm?->current_crops) }}" placeholder="Comma-separated">
        </div>

        <div class="mb-3">
            <label class="form-label">Description</label>
            <textarea name="description" class="form-control" rows="2">{{ old('description', $farm?->description) }}</textarea>
        </div>

        <div class="mb-3">
            <label class="form-label">Notes</label>
            <textarea name="notes" class="form-control" rows="2">{{ old('notes', $farm?->notes) }}</textarea>
        </div>

        <div class="form-check mb-3">
            <input type="checkbox" name="is_active" id="is_active" class="form-check-input" value="1"
                   {{ old('is_active', $farm?->is_active ?? true) ? 'checked' : '' }}>
            <label class="form-check-label" for="is_active">Active</label>
        </div>
    </div>

    <!-- Right Column: GPS Point Picker & Map Preview -->
    <div class="col-lg-7">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="fas fa-map-marked-alt me-1"></i>Farm GPS Boundary Points</span>
                <span id="pointCountBadge" class="badge bg-secondary">0 Points Added</span>
            </div>
            <div class="card-body">
                <p class="text-muted small mb-3">Add GPS coordinates sequentially (minimum 3 points required to generate map polygon).</p>

                <!-- Capture Mode Tabs -->
                <ul class="nav nav-tabs nav-fill mb-3" id="captureModeTabs" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button class="nav-link active" id="tab-live-btn" data-mode="live" type="button" role="tab">
                            <i class="fas fa-walking me-1"></i> Live GPS Capture
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="tab-manual-btn" data-mode="manual" type="button" role="tab">
                            <i class="fas fa-keyboard me-1"></i> Manual GPS Entry
                        </button>
                    </li>
                </ul>

                <!-- Live GPS Capture pane -->
                <div id="pane-live" class="mb-3 bg-light p-2 rounded border">
                    <p class="text-muted small mb-2">Walk to each corner of the farm and tap below to drop a point at your current location. Keep this page open while walking so the GPS stays locked.</p>
                    <button type="button" class="btn btn-primary w-100" id="btnCaptureLivePoint">
                        <i class="fas fa-crosshairs me-1"></i> Capture My Location &amp; Add Point
                    </button>
                    <div id="gpsStatus" class="small mt-2 text-muted">GPS starts when you tap the button.</div>
                    <div id="gpsCaptureMsg" class="small mt-1 d-none"></div>
                </div>

                <!-- Manual GPS Entry pane -->
                <div id="pane-manual" class="row g-2 mb-3 bg-light p-2 rounded border d-none">
                    <p class="text-muted small mb-2">Type in coordinates read off an external GPS device or reference source.</p>
                    <div class="col-md-5">
                        <label class="form-label small mb-1 fw-bold">Latitude</label>
                        <input type="number" step="0.00000001" id="input_lat" class="form-control form-control-sm" placeholder="e.g. 12.823400">
                    </div>
                    <div class="col-md-5">
                        <label class="form-label small mb-1 fw-bold">Longitude</label>
                        <input type="number" step="0.00000001" id="input_lng" class="form-control form-control-sm" placeholder="e.g. 120.875600">
                    </div>
                    <div class="col-md-2 d-flex align-items-end">
                        <button type="button" class="btn btn-primary btn-sm w-100" id="btnAddGpsPoint">
                            <i class="fas fa-plus me-1"></i> Add
                        </button>
                    </div>
                </div>

                <!-- GPS Points Data Table -->
                <div class="table-responsive mb-3">
                    <table class="table table-sm table-bordered bg-white mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>#</th>
                                <th>Latitude</th>
                                <th>Longitude</th>
                                <th>Captured Via</th>
                                <th class="text-center" style="width: 60px;">Action</th>
                            </tr>
                        </thead>
                        <tbody id="gpsPointsTableBody">
                            <tr id="emptyPointsRow">
                                <td colspan="5" class="text-center text-muted small py-3">No GPS points added yet.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div id="boundaryError" class="alert alert-warning small py-2 d-none"></div>

                <!-- Action Controls for Map Preview -->
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <button type="button" id="btnPreviewMap" class="btn btn-success" disabled>
                        <i class="fas fa-map-marked-alt me-1"></i> Fit Map to Points
                    </button>
                    <button type="button" id="btnClearGpsPoints" class="btn btn-sm btn-outline-danger">
                        Clear All Points
                    </button>
                </div>

                <!-- Map Section (HIDDEN UNTIL PREVIEW CLICKED) -->
                <div id="mapContainerWrapper" style="display: none;">
                    <hr>
                    <div id="overlapWarning" class="alert alert-danger mt-2 d-none"></div>
                    <div id="farmMap" style="height: 380px; border-radius: 8px;" class="mb-2"></div>
                    <div class="row small text-muted">
                        <div class="col-md-6">GPS Area: <strong id="gpsArea">—</strong></div>
                        <div class="col-md-6">Center: <strong id="gpsCenter">—</strong></div>
                    </div>
                </div>
            </div>
        </div>

        <input type="hidden" name="polygon_coordinates" id="polygon_coordinates" value="{{ old('polygon_coordinates') }}">
        <input type="hidden" name="location_source" id="location_source" value="{{ old('location_source', $farm?->location_source ?? 'live') }}">
        <input type="hidden" name="display_latitude" id="display_latitude" value="{{ old('display_latitude', $farm?->display_latitude) }}">
        <input type="hidden" name="display_longitude" id="display_longitude" value="{{ old('display_longitude', $farm?->display_longitude) }}">
        @error('polygon_coordinates')<div class="alert alert-danger mt-2">{{ $message }}</div>@enderror
    </div>
</div>

<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script src="{{ asset('js/map-tools.js') }}?v={{ filemtime(public_path('js/map-tools.js')) }}"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const MIN_POINTS = 3;
    const MIN_AREA_HA = 0.001;          // 10 m²: smaller than this is GPS jitter, not a farm
    const DUPLICATE_METERS = 2;         // a new point this close to an existing one is the same spot
    const POOR_ACCURACY_METERS = 30;

    const initialSource = {{ Js::from(old('location_source', $farm?->location_source ?? 'live')) }};
    const hadSavedBoundary = {{ Js::from(count($farm?->polygon_coordinates ?? []) >= 3) }};
    const excludeFarmId = {{ $farm?->id ?? 'null' }};

    const toPoint = p => ({
        lat: parseFloat(p.lat),
        lng: parseFloat(p.lng),
        source: (p.source || initialSource) === 'manual' ? 'manual' : 'live',
        accuracy: p.accuracy != null && isFinite(p.accuracy) ? parseFloat(p.accuracy) : null,
    });
    let gpsPoints = (@json($polygon ?: [])).map(toPoint).filter(p => isFinite(p.lat) && isFinite(p.lng));

    const hiddenPolygon = document.getElementById('polygon_coordinates');
    const form = hiddenPolygon.form;
    const areaInput = document.getElementById('area_hectares');
    const errorEl = document.getElementById('boundaryError');
    const mapWrapper = document.getElementById('mapContainerWrapper');

    areaInput.addEventListener('input', updateAreaComparison);

    let map = null, polygonLayer = null, neighboursLayer = null, markerLayers = [];
    let existingFarms = [];

    // Neighbouring boundaries for the overlap check; redraw once they arrive so edit mode sees them too.
    fetch('{{ route('api.farms.all-polygons') }}' + (excludeFarmId ? '?exclude_farm_id=' + excludeFarmId : ''))
        .then(r => r.json())
        .then(data => {
            existingFarms = (data.farms || []).map(f => ({
                ...f,
                polygon_coordinates: (f.polygon_coordinates || []).map(c => ({ lat: parseFloat(c.lat), lng: parseFloat(c.lng) })),
            }));
            if (isMapVisible()) drawMapPreview();
        })
        .catch(() => {});

    // ── Geometry ────────────────────────────────────────────────────────

    // Geodesic polygon area in hectares (same formula as Farm::calculateAreaFromPolygon and Leaflet.draw).
    function polygonAreaHectares(points) {
        if (points.length < MIN_POINTS) return 0;
        const R = 6378137, rad = Math.PI / 180;
        let area = 0;
        for (let i = 0; i < points.length; i++) {
            const p1 = points[i], p2 = points[(i + 1) % points.length];
            area += ((p2.lng - p1.lng) * rad) * (2 + Math.sin(p1.lat * rad) + Math.sin(p2.lat * rad));
        }
        return Math.abs(area * R * R / 2) / 10000;
    }

    function distanceMeters(a, b) {
        const R = 6371000, rad = Math.PI / 180;
        const dLat = (b.lat - a.lat) * rad, dLng = (b.lng - a.lng) * rad;
        const h = Math.sin(dLat / 2) ** 2 + Math.cos(a.lat * rad) * Math.cos(b.lat * rad) * Math.sin(dLng / 2) ** 2;
        return 2 * R * Math.asin(Math.sqrt(h));
    }

    // Android "approximate location" snaps coordinates to a 1/111° grid (~1 km), the same point
    // anywhere nearby. Seen in the field: 12.882882882882884, 120.78824804751419 (1430/111, 13070/111/cos).
    function isApproximateLocation(p) {
        const a = p.lat * 111;
        const b = p.lng * 111 * Math.cos(p.lat * Math.PI / 180);
        return Math.abs(a - Math.round(a)) < 1e-6 && Math.abs(b - Math.round(b)) < 1e-6;
    }

    const APPROXIMATE_HELP = 'Your phone is only sharing APPROXIMATE location (about 1 km) with the browser, so every point lands on the same spot. ' +
        'Turn on precise location: phone Settings → Apps → Chrome → Permissions → Location → turn on "Use precise location", then reload this page.';

    function centerOf(points) {
        return {
            lat: points.reduce((s, p) => s + p.lat, 0) / points.length,
            lng: points.reduce((s, p) => s + p.lng, 0) / points.length,
        };
    }

    function pointInPolygon(point, polygon) {
        const x = point.lat, y = point.lng;
        let inside = false;
        for (let i = 0, j = polygon.length - 1; i < polygon.length; j = i++) {
            const xi = polygon[i].lat, yi = polygon[i].lng, xj = polygon[j].lat, yj = polygon[j].lng;
            if (((yi > y) !== (yj > y)) && (x < (xj - xi) * (y - yi) / (yj - yi) + xi)) inside = !inside;
        }
        return inside;
    }

    function segmentsIntersect(p1, p2, p3, p4) {
        const d = ((p4.lng - p3.lng) * (p2.lat - p1.lat)) - ((p4.lat - p3.lat) * (p2.lng - p1.lng));
        if (d === 0) return false;
        const ua = (((p4.lat - p3.lat) * (p1.lng - p3.lng)) - ((p4.lng - p3.lng) * (p1.lat - p3.lat))) / d;
        const ub = (((p2.lat - p1.lat) * (p1.lng - p3.lng)) - ((p2.lng - p1.lng) * (p1.lat - p3.lat))) / d;
        return ua >= 0 && ua <= 1 && ub >= 0 && ub <= 1;
    }

    function polygonsOverlap(poly1, poly2) {
        if (poly1.some(p => pointInPolygon(p, poly2)) || poly2.some(p => pointInPolygon(p, poly1))) return true;
        for (let i = 0; i < poly1.length; i++) {
            for (let j = 0; j < poly2.length; j++) {
                if (segmentsIntersect(poly1[i], poly1[(i + 1) % poly1.length], poly2[j], poly2[(j + 1) % poly2.length])) return true;
            }
        }
        return false;
    }

    // A "bow-tie" boundary (points out of walking order) has crossing edges and a wrong area.
    function selfIntersects(points) {
        const n = points.length;
        for (let i = 0; i < n; i++) {
            for (let j = i + 2; j < n; j++) {
                if (i === 0 && j === n - 1) continue; // these two edges share point 0
                if (segmentsIntersect(points[i], points[(i + 1) % n], points[j], points[(j + 1) % n])) return true;
            }
        }
        return false;
    }

    function boundaryProblem(points) {
        if (points.length === 0) return null;
        const approx = points.findIndex(isApproximateLocation);
        if (approx !== -1) {
            return `Pt ${approx + 1} is an approximate location (about 1 km), not a GPS reading. Remove it. ` + APPROXIMATE_HELP;
        }
        if (points.length < MIN_POINTS) {
            return `A boundary needs at least ${MIN_POINTS} points (${points.length} added). Add more, or clear them all to save without a boundary.`;
        }
        if (selfIntersects(points)) {
            return 'The boundary lines cross each other. Remove points and add them in order as you walk around the farm edge.';
        }
        if (polygonAreaHectares(points) < MIN_AREA_HA) {
            return 'The points are on almost the same spot, so the boundary has no real area. Clear them and capture each corner of the farm.';
        }
        return null;
    }

    function findOverlap(points) {
        return existingFarms.find(f => f.polygon_coordinates.length >= MIN_POINTS && polygonsOverlap(points, f.polygon_coordinates));
    }

    // ── UI state ────────────────────────────────────────────────────────

    function isMapVisible() {
        return mapWrapper.style.display !== 'none';
    }

    function showProblem(message) {
        errorEl.textContent = message || '';
        errorEl.classList.toggle('d-none', !message);
    }

    // Registered (farmer-declared) size vs the size of the GPS boundary; mirrors Farm::area_difference_*.
    function updateAreaComparison() {
        const registered = parseFloat(areaInput.value);
        const mapped = gpsPoints.length >= MIN_POINTS && !boundaryProblem(gpsPoints) ? polygonAreaHectares(gpsPoints) : null;
        const diffEl = document.getElementById('cmpDiff');

        document.getElementById('cmpRegistered').textContent = registered > 0 ? registered.toFixed(4) + ' ha' : 'Not entered';
        document.getElementById('cmpMapped').textContent = mapped ? mapped.toFixed(4) + ' ha' : 'No boundary yet';

        diffEl.className = 'text-muted';
        if (!(registered > 0) || !mapped) {
            diffEl.textContent = '—';
            return;
        }
        const pct = Math.round((mapped - registered) / registered * 1000) / 10;
        const ha = (mapped - registered >= 0 ? '+' : '') + (mapped - registered).toFixed(4);
        diffEl.textContent = Math.abs(pct) < 0.05
            ? 'Map matches registered size'
            : `Map is ${Math.abs(pct).toFixed(1)}% ${pct < 0 ? 'smaller' : 'larger'} (${ha} ha)`;
        diffEl.className = Math.abs(pct) <= 10 ? 'text-success' : Math.abs(pct) <= 25 ? 'text-warning' : 'text-danger';
    }

    // The farm's overall location_source is 'live' unless every point was typed in manually
    function updateLocationSource() {
        if (gpsPoints.length === 0) return;
        document.getElementById('location_source').value = gpsPoints.every(p => p.source === 'manual') ? 'manual' : 'live';
    }

    function render() {
        const tbody = document.getElementById('gpsPointsTableBody');
        document.getElementById('pointCountBadge').textContent = `${gpsPoints.length} Point${gpsPoints.length === 1 ? '' : 's'} Added`;
        document.getElementById('btnPreviewMap').disabled = gpsPoints.length === 0;

        hiddenPolygon.value = gpsPoints.length >= MIN_POINTS
            ? JSON.stringify(gpsPoints.map(p => p.accuracy == null ? { lat: p.lat, lng: p.lng, source: p.source } : p))
            : '';

        updateLocationSource();
        updateAreaComparison();
        showProblem(boundaryProblem(gpsPoints));

        if (gpsPoints.length === 0) {
            tbody.innerHTML = `<tr id="emptyPointsRow"><td colspan="5" class="text-center text-muted small py-3">No GPS points added yet.</td></tr>`;
        } else {
            tbody.innerHTML = gpsPoints.map((pt, idx) => `
                <tr>
                    <td><strong>Pt ${idx + 1}</strong></td>
                    <td>${pt.lat.toFixed(8)}</td>
                    <td>${pt.lng.toFixed(8)}</td>
                    <td>
                        <span class="badge ${pt.source === 'manual' ? 'bg-secondary' : 'bg-primary'}">
                            <i class="fas fa-${pt.source === 'manual' ? 'keyboard' : 'walking'} me-1"></i>${pt.source === 'manual' ? 'Manual' : 'Live'}
                        </span>
                        ${pt.accuracy != null ? `<span class="small ${pt.accuracy > POOR_ACCURACY_METERS ? 'text-danger' : 'text-muted'}">±${Math.round(pt.accuracy)} m</span>` : ''}
                        ${isApproximateLocation(pt) ? '<span class="badge bg-danger">Approximate</span>' : ''}
                    </td>
                    <td class="text-center">
                        <button type="button" class="btn btn-outline-danger btn-sm py-0 px-2" data-remove="${idx}">&times;</button>
                    </td>
                </tr>
            `).join('');
        }

        // Plot every point as soon as it's added (live or typed in), not only after a preview click.
        if (gpsPoints.length === 0) {
            mapWrapper.style.display = 'none';
        } else {
            mapWrapper.style.display = 'block';
            drawMapPreview();
        }
    }

    function addPoint(lat, lng, source, accuracy = null) {
        if (!isFinite(lat) || !isFinite(lng)) {
            alert('Please enter valid Latitude and Longitude coordinates.');
            return false;
        }
        if (lat < -90 || lat > 90 || lng < -180 || lng > 180) {
            alert('Coordinates are out of bounds.');
            return false;
        }
        const point = { lat, lng, source, accuracy };
        const sameIdx = gpsPoints.findIndex(p => distanceMeters(p, point) < DUPLICATE_METERS);
        if (sameIdx !== -1) {
            alert(`This is the same spot as Pt ${sameIdx + 1} (${distanceMeters(gpsPoints[sameIdx], point).toFixed(1)} m away). ` +
                  'Move to the next corner of the farm before adding another point.');
            return false;
        }
        gpsPoints.push(point);
        render();
        return true;
    }

    // ── Events ──────────────────────────────────────────────────────────

    document.getElementById('tab-live-btn').addEventListener('click', function () {
        this.classList.add('active');
        document.getElementById('tab-manual-btn').classList.remove('active');
        document.getElementById('pane-live').classList.remove('d-none');
        document.getElementById('pane-manual').classList.add('d-none');
    });
    document.getElementById('tab-manual-btn').addEventListener('click', function () {
        this.classList.add('active');
        document.getElementById('tab-live-btn').classList.remove('active');
        document.getElementById('pane-manual').classList.remove('d-none');
        document.getElementById('pane-live').classList.add('d-none');
    });

    ['input_lat', 'input_lng'].forEach(id => document.getElementById(id).addEventListener('keydown', e => {
        if (e.key !== 'Enter') return;
        e.preventDefault(); // otherwise Enter / the phone's "Go" key submits the whole farm form
        if (id === 'input_lat') document.getElementById('input_lng').focus();
        else document.getElementById('btnAddGpsPoint').click();
    }));

    document.getElementById('btnAddGpsPoint').addEventListener('click', function () {
        const latInput = document.getElementById('input_lat');
        const lngInput = document.getElementById('input_lng');
        if (addPoint(parseFloat(latInput.value), parseFloat(lngInput.value), 'manual')) {
            latInput.value = '';
            lngInput.value = '';
        }
    });

    // ── Live GPS ────────────────────────────────────────────────────────
    // Asking for one position per tap returns the phone's cached network fix (±100–200 m, the same
    // spot every time). A running watch lets the real GPS lock on and follow the walk around the farm.
    const GOOD_ACCURACY_METERS = 20;
    const CAPTURE_WAIT_MS = 15000;      // with a weak signal, wait this long for a better fix, then use the best one
    const SAME_SPOT_WAIT_MS = 2000;     // a good fix still on an existing point after this long means "not moved yet"
    const FIX_MAX_AGE_MS = 5000;
    const GPS_ERRORS = {
        1: 'Location permission is blocked. Allow location for this site in the browser settings, then tap again.',
        2: 'The phone cannot get a location. Turn on Location (GPS) and move to an open area.',
        3: 'Still waiting for GPS. Stay in an open area for a few seconds.',
    };
    const captureBtn = document.getElementById('btnCaptureLivePoint');
    const captureBtnLabel = captureBtn.innerHTML;
    let watchId = null, lastFix = null, gpsError = null, capturing = false;

    function setLine(id, text, tone) {
        const el = document.getElementById(id);
        const colors = { ok: '#198754', warn: '#b45309', error: '#dc3545', muted: '' };
        el.textContent = text;
        el.style.color = colors[tone] || '';
        el.classList.toggle('text-muted', tone === 'muted');
        el.classList.toggle('d-none', !text);
    }

    function startGps() {
        if (watchId !== null) return;
        setLine('gpsStatus', 'Starting GPS…', 'muted');
        watchId = navigator.geolocation.watchPosition(
            pos => {
                gpsError = null;
                lastFix = { lat: pos.coords.latitude, lng: pos.coords.longitude, accuracy: pos.coords.accuracy, time: Date.now() };
                const acc = Math.round(lastFix.accuracy);
                if (isApproximateLocation(lastFix)) {
                    setLine('gpsStatus', APPROXIMATE_HELP, 'error');
                } else if (acc <= GOOD_ACCURACY_METERS) {
                    setLine('gpsStatus', `GPS ready · accuracy ±${acc} m`, 'ok');
                } else {
                    setLine('gpsStatus', `Weak GPS signal · ±${acc} m. Stay in the open and set phone Location to precise / high accuracy.`, 'warn');
                }
            },
            err => {
                gpsError = err;
                if (err.code === 1) {
                    navigator.geolocation.clearWatch(watchId);
                    watchId = null;
                }
                setLine('gpsStatus', GPS_ERRORS[err.code] || 'Unable to read the device location.', 'error');
            },
            { enableHighAccuracy: true, maximumAge: 0 }
        );
    }

    // Warm the GPS up while the form is being filled in (no prompt: only when already allowed).
    if (navigator.geolocation && navigator.permissions?.query) {
        navigator.permissions.query({ name: 'geolocation' })
            .then(p => { if (p.state === 'granted') startGps(); })
            .catch(() => {});
    }

    window.addEventListener('pagehide', () => {
        if (watchId !== null) navigator.geolocation.clearWatch(watchId);
    });

    const sleep = ms => new Promise(resolve => setTimeout(resolve, ms));
    const sameSpotIndex = fix => gpsPoints.findIndex(p => distanceMeters(p, fix) < DUPLICATE_METERS);

    captureBtn.addEventListener('click', async function () {
        if (!navigator.geolocation) {
            setLine('gpsCaptureMsg', 'This browser cannot read GPS. Use Manual GPS Entry instead.', 'error');
            return;
        }
        if (capturing) return;
        capturing = true;
        captureBtn.disabled = true;
        setLine('gpsCaptureMsg', '', 'muted');
        startGps();

        const clicked = Date.now();
        let best = null, sameSpot = -1, approximate = false;
        while (Date.now() - clicked < CAPTURE_WAIT_MS) {
            if (gpsError?.code === 1) break;
            const fix = lastFix;
            if (fix && isApproximateLocation(fix)) { approximate = true; break; }
            if (fix && Date.now() - fix.time <= FIX_MAX_AGE_MS) {
                const dup = sameSpotIndex(fix);
                if (dup === -1) {
                    if (!best || fix.accuracy <= best.accuracy) best = fix;
                    if (fix.accuracy <= GOOD_ACCURACY_METERS) { best = fix; break; }
                } else if (fix.accuracy <= GOOD_ACCURACY_METERS && Date.now() - clicked >= SAME_SPOT_WAIT_MS) {
                    sameSpot = dup;
                    break;
                }
            }
            captureBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> ' +
                (fix ? `Getting a better GPS fix… ±${Math.round(fix.accuracy)} m` : 'Getting GPS location…');
            await sleep(250);
        }

        capturing = false;
        captureBtn.disabled = false;
        captureBtn.innerHTML = captureBtnLabel;

        if (approximate) {
            setLine('gpsCaptureMsg', APPROXIMATE_HELP, 'error');
            return;
        }
        if (best) {
            addPoint(best.lat, best.lng, 'live', best.accuracy);
            setLine('gpsCaptureMsg', `Pt ${gpsPoints.length} added (±${Math.round(best.accuracy)} m). Walk to the next corner and tap again.`, 'ok');
            return;
        }
        if (gpsError?.code === 1) {
            setLine('gpsCaptureMsg', GPS_ERRORS[1], 'error');
            return;
        }
        if (sameSpot !== -1) {
            setLine('gpsCaptureMsg', `You are still at Pt ${sameSpot + 1}. Walk to the next corner of the farm, then tap again.`, 'warn');
        } else if (lastFix && sameSpotIndex(lastFix) !== -1) {
            // weak signal and the reading never moved: GPS hasn't locked, it's not the user standing still
            setLine('gpsCaptureMsg', `GPS has not locked on yet (±${Math.round(lastFix.accuracy)} m), so the location is not updating. ` +
                'Stand in an open area away from trees and roofs, wait until the status says "GPS ready", then tap again. ' +
                'Or use Manual GPS Entry with a GPS device.', 'warn');
        } else {
            setLine('gpsCaptureMsg', 'No GPS reading yet. Stay in an open area for a few seconds, then tap again.', 'warn');
        }
    });

    document.getElementById('gpsPointsTableBody').addEventListener('click', function (e) {
        const btn = e.target.closest('[data-remove]');
        if (!btn) return;
        gpsPoints.splice(parseInt(btn.dataset.remove, 10), 1);
        render();
    });

    document.getElementById('btnClearGpsPoints').addEventListener('click', function () {
        if (gpsPoints.length && !confirm('Remove all boundary points?')) return;
        gpsPoints = [];
        render();
    });

    document.getElementById('btnPreviewMap').addEventListener('click', function () {
        if (gpsPoints.length === 0) return;
        mapWrapper.style.display = 'block';
        drawMapPreview();
    });

    form.addEventListener('submit', function (e) {
        const problem = boundaryProblem(gpsPoints);
        if (problem) {
            e.preventDefault();
            showProblem(problem);
            errorEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
            return;
        }
        if (gpsPoints.length === 0 && hadSavedBoundary &&
            !confirm('All boundary points were removed. Save the farm without a boundary?')) {
            e.preventDefault();
            return;
        }
        if (gpsPoints.length >= MIN_POINTS) {
            const c = centerOf(gpsPoints);
            document.getElementById('display_latitude').value = c.lat.toFixed(8);
            document.getElementById('display_longitude').value = c.lng.toFixed(8);
        }
    });

    // ── Map ─────────────────────────────────────────────────────────────

    function drawMapPreview() {
        const latLngs = gpsPoints.map(p => [p.lat, p.lng]);

        if (!map) {
            map = L.map('farmMap');
            AgriMap.enhance(map);
            neighboursLayer = L.layerGroup().addTo(map);
        }

        markerLayers.forEach(m => map.removeLayer(m));
        markerLayers = latLngs.map((coord, idx) => L.marker(coord).addTo(map).bindPopup(`Point ${idx + 1}`));
        if (polygonLayer) map.removeLayer(polygonLayer);

        neighboursLayer.clearLayers();
        existingFarms.forEach(f => {
            if (f.polygon_coordinates.length < MIN_POINTS) return;
            const label = document.createElement('div');
            label.innerHTML = '<strong></strong><br>Farmer: <span></span>';
            label.querySelector('strong').textContent = f.farm_name;
            label.querySelector('span').textContent = f.farmer_name;
            L.polygon(f.polygon_coordinates.map(c => [c.lat, c.lng]), { color: '#dc3545', weight: 2, fillOpacity: 0.15, dashArray: '5,5' })
                .bindPopup(label)
                .addTo(neighboursLayer);
        });

        polygonLayer = null;
        const c = centerOf(gpsPoints);
        if (gpsPoints.length === 1) {
            map.setView(latLngs[0], 18);
        } else if (gpsPoints.length === 2) {
            polygonLayer = L.polyline(latLngs, { color: '#28a745', weight: 3, dashArray: '6,6' }).addTo(map);
            map.fitBounds(polygonLayer.getBounds(), { padding: [30, 30], maxZoom: 19 });
        } else {
            polygonLayer = L.polygon(latLngs, { color: '#28a745', fillColor: '#28a745', fillOpacity: 0.35 }).addTo(map);
            map.fitBounds(polygonLayer.getBounds(), { padding: [30, 30], maxZoom: 19 });
        }
        document.getElementById('gpsCenter').textContent = c.lat.toFixed(6) + ', ' + c.lng.toFixed(6);
        if (gpsPoints.length < MIN_POINTS) {
            document.getElementById('gpsArea').textContent = `— (add ${MIN_POINTS - gpsPoints.length} more point${MIN_POINTS - gpsPoints.length === 1 ? '' : 's'})`;
            document.getElementById('overlapWarning').classList.add('d-none');
            setTimeout(() => map.invalidateSize(), 200);
            return;
        }

        document.getElementById('display_latitude').value = c.lat.toFixed(8);
        document.getElementById('display_longitude').value = c.lng.toFixed(8);
        document.getElementById('gpsArea').textContent = polygonAreaHectares(gpsPoints).toFixed(4) + ' ha';

        const overlap = findOverlap(gpsPoints);
        const warningEl = document.getElementById('overlapWarning');
        const bad = overlap || boundaryProblem(gpsPoints);
        if (overlap) {
            warningEl.textContent = `This boundary overlaps with existing farm "${overlap.farm_name}". Please adjust points.`;
        }
        warningEl.classList.toggle('d-none', !overlap);
        polygonLayer.setStyle(bad ? { color: '#dc3545', fillColor: '#dc3545' } : { color: '#28a745', fillColor: '#28a745' });

        setTimeout(() => map.invalidateSize(), 200);
    }

    // Initial render
    render();
});
</script>