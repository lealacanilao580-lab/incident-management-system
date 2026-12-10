
<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

require_login();

if (($_SESSION['user']['role'] ?? '') !== 'admin') {
    header("Location: ../index.php");
    exit;
}

$pageTitle = "Incident Map";

// Retrieve incidents that have valid coordinates.
$stmt = $pdo->query("
    SELECT
        id,
        report_code,
        incident_type,
        incident_date,
        incident_time,
        location,
        latitude,
        longitude,
        status,
        description
    FROM incidents
    WHERE latitude IS NOT NULL
      AND longitude IS NOT NULL
      AND latitude BETWEEN -90 AND 90
      AND longitude BETWEEN -180 AND 180
    ORDER BY created_at DESC
");

$incidents = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Prepare incident data for the map.
$mapIncidents = [];

foreach ($incidents as $incident) {

    $mapIncidents[] = [
        'id' => (int)$incident['id'],
        'report_code' => $incident['report_code'],
        'incident_type' => $incident['incident_type'],
        'incident_date' => $incident['incident_date'],
        'incident_time' => $incident['incident_time'],
        'location' => $incident['location'],
        'latitude' => (float)$incident['latitude'],
        'longitude' => (float)$incident['longitude'],
        'status' => $incident['status'],
        'description' => $incident['description']
    ];
}

// Count incidents by status.
$statusCounts = [
    'Pending' => 0,
    'Verified' => 0,
    'Assigned' => 0,
    'Ongoing' => 0,
    'Resolved' => 0,
    'Rejected' => 0
];

foreach ($mapIncidents as $incident) {
    if (isset($statusCounts[$incident['status']])) {
        $statusCounts[$incident['status']]++;
    }
}

$totalMapped = count($mapIncidents);

// Count reports without usable coordinates.
$withoutCoordinates = (int)$pdo->query("
    SELECT COUNT(*)
    FROM incidents
    WHERE latitude IS NULL
       OR longitude IS NULL
       OR latitude NOT BETWEEN -90 AND 90
       OR longitude NOT BETWEEN -180 AND 180
")->fetchColumn();

require_once __DIR__ . '/../includes/header.php';
?>

<link
    rel="stylesheet"
    href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"
>

<style>
.incident-map-page {
    padding: 20px 0 30px;
    background: #f6f8f6;
    min-height: calc(100vh - 120px);
}
.incident-map-page > .container { max-width: 1420px; }
.incident-map-page h1 {
    color: #174b35;
    font-size: clamp(25px, 2.5vw, 31px);
    line-height: 1.2;
    font-weight: 750;
    margin: 5px 0 6px;
}
.incident-map-page .map-page-description {
    color: #748078;
    font-size: 12px;
    margin: 0;
    line-height: 1.5;
}
.incident-map-page .map-page-heading { margin-bottom: 16px !important; }

.map-stat-card,
.map-container-card,
.map-legend-card {
    background: var(--white, #fff);
    border: 1px solid var(--border, #e5e5e5);
    border-radius: 16px;
    padding: 18px 20px;
    box-shadow: 0 3px 12px rgba(25, 65, 45, .035);
}

.map-stat-label {
    color: #68776e;
    font-size: 12px;
    font-weight: 650;
}

.map-stat-number {
    color: #203c2d;
    font-size: 27px;
    line-height: 1.15;
    font-weight: 780;
    margin-top: 9px;
}

.map-container-card {
    margin-top: 16px;
    padding: 18px 20px;
}

.map-container-card h2 {
    color: #174b35;
    font-size: 19px;
    font-weight: 750;
    margin-bottom: 5px;
}

#incidentMap {
    width: 100%;
    height: 500px;
    border-radius: 12px;
    z-index: 1;
    margin-top: 14px;
}

.map-legend-card {
    margin-top: 16px;
}

.map-legend {
    display: flex;
    flex-wrap: wrap;
    gap: 14px 20px;
    margin-top: 12px;
}

.legend-item {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 12px;
}

.legend-dot {
    width: 13px;
    height: 13px;
    border-radius: 50%;
    display: inline-block;
}

.legend-pending {
    background: #e0a800;
}

.legend-verified {
    background: #2878c7;
}

.legend-assigned {
    background: #7652b5;
}

.legend-ongoing {
    background: #e56b27;
}

.legend-resolved {
    background: #268b4b;
}

.legend-rejected {
    background: #c93636;
}

.map-popup {
    min-width: 210px;
    font-family: Arial, sans-serif;
}

.map-popup h6 {
    font-weight: 700;
    margin-bottom: 8px;
}

.map-popup p {
    font-size: 12px;
    margin-bottom: 5px;
}

.map-popup-link {
    display: inline-block;
    margin-top: 8px;
    background: #236b3a;
    color: white !important;
    padding: 7px 12px;
    border-radius: 6px;
    text-decoration: none;
    font-size: 12px;
    font-weight: 600;
}

.map-popup-link:hover {
    background: #194f2b;
}

.map-warning { margin-top: 12px; margin-bottom: 0; }
.incident-map-page .btn {
    min-height: 38px;
    padding: 8px 13px;
    border-radius: 8px;
    font-size: 12px;
    font-weight: 650;
}
.map-legend-card h2 {
    color: #174b35;
    font-size: 17px;
    font-weight: 750;
    margin: 0;
}

@media(max-width: 768px) {
    .incident-map-page {
        padding: 16px 0 24px;
    }

    #incidentMap {
        height: 420px;
    }

    .map-legend {
        gap: 12px;
    }
    .incident-map-page .map-stat-card,
    .incident-map-page .map-container-card,
    .incident-map-page .map-legend-card { padding: 15px; }
}
</style>

<section class="incident-map-page">
    <div class="container">

        <!-- PAGE HEADING -->
        <div class="map-page-heading">
            <span class="eyebrow">INCIDENT MONITORING</span>
            <h1>Incident Map</h1>
            <p class="map-page-description">
                Monitor the geographical locations of reported incidents in Lemery, Batangas.
            </p>
        </div>

        <!-- SUMMARY CARDS -->
        <div class="row g-3">

            <div class="col-md-4">
                <div class="map-stat-card">
                    <div class="map-stat-label">
                        Mapped Incidents
                    </div>
                    <div class="map-stat-number">
                        <?= $totalMapped ?>
                    </div>
                </div>
            </div>

            <div class="col-md-4">
                <div class="map-stat-card">
                    <div class="map-stat-label">
                        Incidents Without Coordinates
                    </div>
                    <div class="map-stat-number">
                        <?= $withoutCoordinates ?>
                    </div>
                </div>
            </div>

            <div class="col-md-4">
                <div class="map-stat-card">
                    <div class="map-stat-label">
                        Ongoing Incidents
                    </div>
                    <div class="map-stat-number">
                        <?= $statusCounts['Ongoing'] ?>
                    </div>
                </div>
            </div>

        </div>

        <!-- INCIDENT MAP -->
        <div class="map-container-card">

            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">

                <div>
                    <h2>Reported Incident Locations</h2>
                    <p class="text-muted mb-0">
                        Select a marker to view incident information.
                    </p>
                </div>

                <button
                    type="button"
                    class="btn btn-light-outline"
                    id="resetMap"
                >
                    Reset Map View
                </button>

            </div>

            <?php if ($totalMapped === 0): ?>

                <div class="alert alert-info mt-3">
                    No incidents with valid map coordinates are currently available.
                    Incidents must have latitude and longitude values before they can appear on this map.
                </div>

            <?php endif; ?>

            <div id="incidentMap"></div>

            <?php if ($withoutCoordinates > 0): ?>
                <div class="alert alert-warning map-warning">
                    <?= $withoutCoordinates ?> incident(s) cannot be displayed because they do not have valid coordinates.
                    Check the location information in the incident records.
                </div>
            <?php endif; ?>

        </div>

        <!-- MAP LEGEND -->
        <div class="map-legend-card">

            <h2 class="mb-0">Incident Status Legend</h2>

            <div class="map-legend">

                <div class="legend-item">
                    <span class="legend-dot legend-pending"></span>
                    Pending (<?= $statusCounts['Pending'] ?>)
                </div>

                <div class="legend-item">
                    <span class="legend-dot legend-verified"></span>
                    Verified (<?= $statusCounts['Verified'] ?>)
                </div>

                <div class="legend-item">
                    <span class="legend-dot legend-assigned"></span>
                    Assigned (<?= $statusCounts['Assigned'] ?>)
                </div>

                <div class="legend-item">
                    <span class="legend-dot legend-ongoing"></span>
                    Ongoing (<?= $statusCounts['Ongoing'] ?>)
                </div>

                <div class="legend-item">
                    <span class="legend-dot legend-resolved"></span>
                    Resolved (<?= $statusCounts['Resolved'] ?>)
                </div>

                <div class="legend-item">
                    <span class="legend-dot legend-rejected"></span>
                    Rejected (<?= $statusCounts['Rejected'] ?>)
                </div>

            </div>

        </div>

    </div>
</section>

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>

<script>
document.addEventListener("DOMContentLoaded", function () {

    // Incident information generated by PHP.
    const incidents = <?= json_encode(
        $mapIncidents,
        JSON_HEX_TAG |
        JSON_HEX_APOS |
        JSON_HEX_AMP |
        JSON_HEX_QUOT
    ) ?>;

    // Initial map location: Lemery, Batangas.
    const lemeryCenter = [13.88, 120.91];

    const map = L.map('incidentMap').setView(lemeryCenter, 13);

    // OpenStreetMap tiles.
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; OpenStreetMap contributors'
    }).addTo(map);

    // Marker colors based on incident status.
    const markerColors = {
        'Pending': '#e0a800',
        'Verified': '#2878c7',
        'Assigned': '#7652b5',
        'Ongoing': '#e56b27',
        'Resolved': '#268b4b',
        'Rejected': '#c93636'
    };

    const markers = [];

    // Create a colored map marker.
    function createMarker(incident) {

        const color = markerColors[incident.status] || '#555';

        const markerIcon = L.divIcon({
            className: '',
            html: `
                <div style="
                    width: 18px;
                    height: 18px;
                    background: ${color};
                    border: 3px solid white;
                    border-radius: 50%;
                    box-shadow: 0 2px 6px rgba(0,0,0,.4);
                "></div>
            `,
            iconSize: [18, 18],
            iconAnchor: [9, 9]
        });

        const marker = L.marker(
            [incident.latitude, incident.longitude],
            { icon: markerIcon }
        ).addTo(map);

        // Create popup content safely using text nodes.
        const popup = document.createElement('div');
        popup.className = 'map-popup';

        const heading = document.createElement('h6');
        heading.textContent = incident.report_code;
        popup.appendChild(heading);

        function addDetail(label, value) {
            const paragraph = document.createElement('p');
            paragraph.textContent = label + ': ' + (value || 'Not provided');
            popup.appendChild(paragraph);
        }

        addDetail('Incident', incident.incident_type);
        addDetail('Location', incident.location);
        addDetail('Date', incident.incident_date);
        addDetail('Time', incident.incident_time);
        addDetail('Status', incident.status);

        const link = document.createElement('a');
        link.className = 'map-popup-link';
        link.href = 'incident_details.php?id='
            + encodeURIComponent(incident.id);
        link.textContent = 'View Incident Details';

        popup.appendChild(link);

        marker.bindPopup(popup);

        markers.push(marker);
    }

    // Add all incident markers.
    incidents.forEach(function (incident) {
        createMarker(incident);
    });

    // Automatically adjust map to show all markers.
    if (markers.length > 0) {

        const markerGroup = L.featureGroup(markers);

        map.fitBounds(markerGroup.getBounds(), {
            padding: [40, 40],
            maxZoom: 15
        });

    }

    // Reset map to Lemery.
    document.getElementById('resetMap').addEventListener('click', function () {

        if (markers.length > 0) {

            const markerGroup = L.featureGroup(markers);

            map.fitBounds(markerGroup.getBounds(), {
                padding: [40, 40],
                maxZoom: 15
            });

        } else {

            map.setView(lemeryCenter, 13);

        }

    });

});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
