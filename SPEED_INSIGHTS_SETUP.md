# Vercel Speed Insights Setup

This document describes the Vercel Speed Insights integration for the Medical-RDV project.

## What is Vercel Speed Insights?

Vercel Speed Insights provides real-time performance monitoring for your web application, tracking metrics like:
- First Contentful Paint (FCP)
- Largest Contentful Paint (LCP)
- First Input Delay (FID)
- Cumulative Layout Shift (CLS)
- Time to First Byte (TTFB)

## Implementation

This project uses vanilla JavaScript/HTML/PHP, so Speed Insights is implemented using the script-based approach.

### Files Modified

The following files have been updated to include the Speed Insights tracking script:

1. **index.html** - Main landing page
2. **pages/dashboard-admin.php** - Admin dashboard
3. **pages/dashboard-medecin.php** - Doctor dashboard
4. **pages/dashboard-patient.php** - Patient dashboard
5. **pages/login.php** - Login page
6. **pages/medecin-profil.php** - Doctor profile page
7. **pages/medecins.php** - Doctors listing page
8. **pages/register.php** - Registration page
9. **diagnostic.php** - Diagnostic utility page

### Integration Code

Each page includes the following script before the closing `</head>` tag:

```html
<script>
  window.si = window.si || function () { (window.siq = window.siq || []).push(arguments); };
</script>
<script defer src="/_vercel/speed-insights/script.js"></script>
```

### Reusable Include (PHP Pages)

For PHP pages that may be added in the future, a reusable include file has been created:

**includes/speed-insights.php**

You can include this in new PHP pages:

```php
<?php include_once __DIR__ . '/../includes/speed-insights.php'; ?>
```

Place this in the `<head>` section of your HTML.

## Enabling Speed Insights

To activate Speed Insights for this project:

1. **Log in to Vercel Dashboard**: Go to [vercel.com](https://vercel.com) and log in
2. **Select Your Project**: Navigate to the Medical-RDV project
3. **Go to Speed Insights**: Click on "Speed Insights" in the project navigation
4. **Click Enable**: Click the "Enable Speed Insights" button
5. **Deploy**: The next deployment will activate Speed Insights

## Viewing Metrics

After enabling and deploying:

1. Wait for users to visit your site (it may take a few hours or days to collect data)
2. Go to your project dashboard on Vercel
3. Click "Speed Insights" to view performance metrics
4. Analyze the data to identify performance bottlenecks

## Technical Details

- **Endpoint**: The script loads from `/_vercel/speed-insights/script.js`
- **Automatic Tracking**: Once loaded, the script automatically tracks Core Web Vitals
- **No Configuration Needed**: The default configuration works for most use cases
- **Privacy**: Speed Insights respects user privacy and complies with GDPR

## Support

For more information:
- [Vercel Speed Insights Documentation](https://vercel.com/docs/speed-insights)
- [Speed Insights Quickstart](https://vercel.com/docs/speed-insights/quickstart)
