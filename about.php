
<?php
$pageTitle = "About";
require_once __DIR__ . '/includes/header.php';
?>

<section class="page-hero">
    <div class="container">

        <span class="eyebrow">ABOUT THE PLATFORM</span>

        <h1>
            Supporting a more organized way to report incidents.
        </h1>

        <p>
            The Lemery Incident Portal is a proposed web-based platform
            for reporting, monitoring, and managing incidents within
            Lemery, Batangas.
        </p>

    </div>
</section>

<section class="section-pad">
    <div class="container narrow-content">

        <h2>Our Purpose</h2>

        <p>
            The system aims to give residents a convenient way to submit
            incident information and help authorized personnel review
            reports, monitor their status, and coordinate appropriate responses.
        </p>

        <h2 class="mt-5">Incidents Covered</h2>

        <div class="topic-grid">
            <span>Road Accidents</span>
            <span>Fire Incidents</span>
            <span>Medical Emergencies</span>
            <span>Theft</span>
            <span>Community Disturbances</span>
            <span>Other Unexpected Incidents</span>
        </div>

        <h2 class="mt-5">System Limitations</h2>

        <p>
            This website does not provide rescue operations, medical
            treatment, or direct emergency dispatch. It cannot guarantee
            the accuracy of submitted reports, immediate response, or
            resolution. Location accuracy and notifications may depend
            on device permissions, service availability, and network coverage.
        </p>

        <div id="emergency" class="emergency-note mt-5">

            <strong>Emergency Reminder</strong>

            <p>
                For urgent situations, contact the appropriate emergency
                services or local authorities directly. Do not rely on
                this website as your only way to request immediate help.
            </p>

        </div>

    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
