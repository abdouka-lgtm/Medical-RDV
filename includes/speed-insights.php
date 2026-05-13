<?php
// ============================================================
//  Vercel Speed Insights Integration
// ============================================================
// This snippet adds Vercel Speed Insights tracking to the application.
// Include this file in the <head> section of your HTML pages.
//
// Usage: <?php include_once __DIR__ . '/../includes/speed-insights.php'; ?>
// ============================================================
?>
<script>
  window.si = window.si || function () { (window.siq = window.siq || []).push(arguments); };
</script>
<script defer src="/_vercel/speed-insights/script.js"></script>
