<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';

// Logged-in users skip the pitch and go straight to work.
if (current_user() !== null) {
    //header('Location: pages/dashboard.php');
    //exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>SHRUTI: Semantic Hybrid Retrieval for Unified Trustworthy Industrial Intelligence</title>
<meta name="description" content="One place for every SOP, manual, and inspection report — with AI that catches when they quietly disagree.">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@500;600;700&family=IBM+Plex+Mono:wght@400;500;600&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/css/landing.css">
</head>
<body>

<header class="lp-nav">
<div class="container">
  <div class="lp-brand">
    <span class="lp-brand-mark">S</span> <strong>SHRUTI</strong>
    <span class="lp-brand-tagline" style="display:block; font-size:0.65rem; font-weight:500; letter-spacing:0.03em; opacity:0.65; margin-top:2px;">Semantic Hybrid Retrieval for Unified Trustworthy Industrial Intelligence</span>
  </div>
  <div class="lp-nav-links">
      <a href="https://github.com/aadarshsenapati/shruti" target="_blank" rel="noopener" aria-label="View source on GitHub" title="View source on GitHub" class="lp-footer-icon" style="display:inline-flex; align-items:center; vertical-align:middle;">
      <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 .5C5.73.5.98 5.24.98 11.52c0 5.02 3.26 9.28 7.78 10.78.57.1.78-.25.78-.55 0-.27-.01-1.16-.02-2.11-3.17.69-3.84-1.34-3.84-1.34-.52-1.32-1.27-1.67-1.27-1.67-1.04-.71.08-.7.08-.7 1.15.08 1.75 1.18 1.75 1.18 1.02 1.75 2.67 1.24 3.32.95.1-.74.4-1.24.72-1.53-2.53-.29-5.19-1.27-5.19-5.63 0-1.24.44-2.26 1.17-3.06-.12-.29-.51-1.45.11-3.02 0 0 .96-.31 3.14 1.17a10.9 10.9 0 0 1 5.72 0c2.18-1.48 3.14-1.17 3.14-1.17.62 1.57.23 2.73.11 3.02.73.8 1.17 1.82 1.17 3.06 0 4.37-2.67 5.34-5.21 5.62.41.36.77 1.06.77 2.14 0 1.55-.01 2.79-.01 3.17 0 .3.2.66.79.55A11.03 11.03 0 0 0 23.02 11.5C23.02 5.24 18.27.5 12 .5Z"/></svg>
    </a>
    <a class="lp-btn lp-btn-ghost" href="#features" >Features</a>
    <a class="lp-btn lp-btn-ghost" href="#how">How it works</a>
    <a class="lp-btn lp-btn-ghost" href="plant-brain-user-guide.pdf" target="_blank">Guide</a>
    
    <a href="login.php" class="lp-btn lp-btn-ghost">Log in</a>
    <a href="signup.php" class="lp-btn lp-btn-primary">Sign up</a>
  </div>
  
  <!-- Mobile Toggle Button -->
	<button class="lp-menu-toggle" id="menuToggle">
		☰
	</button>

	<div class="lp-nav-links lp-menu-toggle" id="mobileMenu">
		<a class="lp-btn lp-btn-ghost" href="#features">Features</a>
		<a class="lp-btn lp-btn-ghost" href="#how">How it works</a>
		<a class="lp-btn lp-btn-ghost" href="plant-brain-user-guide.pdf" target="_blank">Guide</a>
		<a class="lp-btn lp-btn-ghost lp-btn-icon" href="https://github.com/aadarshsenapati/shruti" target="_blank" rel="noopener" aria-label="View source on GitHub" title="View source on GitHub">
      <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 .5C5.73.5.98 5.24.98 11.52c0 5.02 3.26 9.28 7.78 10.78.57.1.78-.25.78-.55 0-.27-.01-1.16-.02-2.11-3.17.69-3.84-1.34-3.84-1.34-.52-1.32-1.27-1.67-1.27-1.67-1.04-.71.08-.7.08-.7 1.15.08 1.75 1.18 1.75 1.18 1.02 1.75 2.67 1.24 3.32.95.1-.74.4-1.24.72-1.53-2.53-.29-5.19-1.27-5.19-5.63 0-1.24.44-2.26 1.17-3.06-.12-.29-.51-1.45.11-3.02 0 0 .96-.31 3.14 1.17a10.9 10.9 0 0 1 5.72 0c2.18-1.48 3.14-1.17 3.14-1.17.62 1.57.23 2.73.11 3.02.73.8 1.17 1.82 1.17 3.06 0 4.37-2.67 5.34-5.21 5.62.41.36.77 1.06.77 2.14 0 1.55-.01 2.79-.01 3.17 0 .3.2.66.79.55A11.03 11.03 0 0 0 23.02 11.5C23.02 5.24 18.27.5 12 .5Z"/></svg>
    </a>
		<a href="login.php" class="lp-btn lp-btn-ghost">Log in</a>
		<a href="signup.php" class="lp-btn lp-btn-primary">Sign up</a>
	</div>
</div>
</header>

<section class="lp-hero">
  <div class="container">
  <div class="lp-hero-text">
    <div class="lp-eyebrow">INDUSTRIAL KNOWLEDGE INTELLIGENCE</div>
    <h1>Your plant's documents,<br>finally talking to<br>each other.</h1>
    <p class="lp-hero-sub">
      Every SOP, OEM manual, safety sheet, and inspection report — in one place, cross-checked automatically.
      SHRUTI reads what's already on file and tells you the moment two documents quietly disagree about
      the same pump, the same reactor, the same pressure limit.
    </p>
    <div class="lp-hero-ctas">
      <a href="/signup.php" class="lp-btn lp-btn-primary lp-btn-lg">Get started</a>
      <a href="/login.php" class="lp-btn lp-btn-ghost lp-btn-lg">Log in</a>
    </div>
    <div class="lp-readout">
      <div class="lp-readout-item"><span class="lp-readout-num">16</span><span class="lp-readout-label">AI capabilities</span></div>
      <div class="lp-readout-divider"></div>
      <div class="lp-readout-item"><span class="lp-readout-num">24/7</span><span class="lp-readout-label">Contradiction detection</span></div>
      <div class="lp-readout-divider"></div>
      <div class="lp-readout-item"><span class="lp-readout-num">0</span><span class="lp-readout-label">Guessed answers — cited or declined</span></div>
    </div>
  </div>
  
  <div class="lp-hero-art" aria-hidden="true">
    <svg viewBox="0 0 480 520" xmlns="http://www.w3.org/2000/svg">
      <defs>
        <pattern id="grid" width="24" height="24" patternUnits="userSpaceOnUse">
          <path d="M 24 0 L 0 0 0 24" fill="none" stroke="#2A323C" stroke-width="0.6"/>
        </pattern>
      </defs>
      <rect x="0" y="0" width="480" height="520" fill="url(#grid)" opacity="0.5"/>

      <!-- Vessel body -->
      <rect x="150" y="90" width="140" height="260" rx="14" fill="none" stroke="#F2A61D" stroke-width="2"/>
      <ellipse cx="220" cy="90" rx="70" ry="16" fill="none" stroke="#F2A61D" stroke-width="2"/>
      <ellipse cx="220" cy="350" rx="70" ry="16" fill="none" stroke="#F2A61D" stroke-width="2"/>

      <!-- Internal agitator shaft -->
      <line x1="220" y1="106" x2="220" y2="334" stroke="#3A4450" stroke-width="2" stroke-dasharray="2 4"/>
      <line x1="185" y1="220" x2="255" y2="220" stroke="#3A4450" stroke-width="2"/>
      <line x1="185" y1="260" x2="255" y2="260" stroke="#3A4450" stroke-width="2"/>

      <!-- Inlet pipe -->
      <path d="M 60 140 H 150" fill="none" stroke="#5A6472" stroke-width="10" stroke-linecap="round"/>
      <path d="M 60 140 H 150" fill="none" stroke="#2A323C" stroke-width="10" stroke-linecap="round" stroke-dasharray="1 10" opacity="0.4"/>

      <!-- Outlet pipe -->
      <path d="M 290 300 H 400 V 380" fill="none" stroke="#5A6472" stroke-width="10" stroke-linecap="round"/>

      <!-- Pressure gauge -->
      <circle cx="220" cy="150" r="22" fill="#12151A" stroke="#F2A61D" stroke-width="2"/>
      <line x1="220" y1="150" x2="230" y2="138" stroke="#F2A61D" stroke-width="2" stroke-linecap="round"/>
      <circle cx="220" cy="150" r="2.5" fill="#F2A61D"/>

      <!-- Callout: Pressure gauge -->
      <line x1="242" y1="140" x2="330" y2="110" stroke="#9AA3AD" stroke-width="1" stroke-dasharray="3 3"/>
      <circle cx="330" cy="110" r="2.5" fill="#9AA3AD"/>
      <text x="338" y="114" font-family="IBM Plex Mono, monospace" font-size="12" fill="#E6E8EA">Pressure gauge</text>
      <text x="338" y="128" font-family="IBM Plex Mono, monospace" font-size="10" fill="#9AA3AD">max_pressure_bar</text>

      <!-- Callout: Inspection port -->
      <circle cx="180" cy="200" r="6" fill="none" stroke="#F2A61D" stroke-width="2"/>
      <line x1="174" y1="200" x2="90" y2="200" stroke="#9AA3AD" stroke-width="1" stroke-dasharray="3 3"/>
      <circle cx="90" cy="200" r="2.5" fill="#9AA3AD"/>
      <text x="20" y="196" font-family="IBM Plex Mono, monospace" font-size="12" fill="#E6E8EA" text-anchor="start">Inspection</text>
      <text x="20" y="210" font-family="IBM Plex Mono, monospace" font-size="10" fill="#9AA3AD" text-anchor="start">port</text>

      <!-- Callout: Seal -->
      <circle cx="260" cy="330" r="6" fill="none" stroke="#E8483A" stroke-width="2"/>
      <line x1="266" y1="330" x2="340" y2="360" stroke="#9AA3AD" stroke-width="1" stroke-dasharray="3 3"/>
      <circle cx="340" cy="360" r="2.5" fill="#9AA3AD"/>
      <text x="348" y="358" font-family="IBM Plex Mono, monospace" font-size="12" fill="#E6E8EA">Mechanical seal</text>
      <text x="348" y="372" font-family="IBM Plex Mono, monospace" font-size="10" fill="#E8483A">2 sources disagree</text>

      <!-- Base plate -->
      <rect x="130" y="366" width="180" height="10" rx="3" fill="none" stroke="#5A6472" stroke-width="2"/>
      <line x1="150" y1="376" x2="150" y2="392" stroke="#5A6472" stroke-width="2"/>
      <line x1="290" y1="376" x2="290" y2="392" stroke="#5A6472" stroke-width="2"/>

      <!-- Nameplate -->
      <rect x="170" y="404" width="100" height="34" rx="3" fill="#1B2027" stroke="#F2A61D" stroke-width="1.5"/>
      <text x="220" y="418" font-family="IBM Plex Mono, monospace" font-size="9" fill="#F2A61D" text-anchor="middle">REACTOR R-12</text>
      <text x="220" y="430" font-family="IBM Plex Mono, monospace" font-size="8" fill="#9AA3AD" text-anchor="middle">3 docs on file</text>
    </svg>
  </div>
  </div>
</section>

<section class="lp-section" id="features">
  <div class="lp-section-head">
    <div class="lp-eyebrow">ALL 16 CAPABILITIES</div>
    <h2>Four jobs, done automatically</h2>
  </div>

  <div class="lp-feature-groups">
    <div class="lp-feature-group">
      <h3>Document intelligence</h3>
      <ul>
        <li><b>Universal ingestion</b> — PDFs, scans, images, auto-classified and indexed</li>
        <li><b>Cross-document contradiction detection</b> — the core feature: catches disagreeing numbers across your SOPs, manuals, and safety sheets</li>
        <li><b>Knowledge graph</b> — assets, documents, people, regulations, all linked</li>
        <li><b>Expert copilot (RAG)</b> — ask questions, get cited answers, or an honest "not enough evidence"</li>
        <li><b>Enterprise search</b> — full-text across every asset, document, and incident</li>
      </ul>
    </div>
    <div class="lp-feature-group">
      <h3>Maintenance &amp; safety</h3>
      <ul>
        <li><b>Maintenance timeline</b> — install, inspect, leak, repair, failure, replace — one visual history</li>
        <li><b>RCA agent</b> — pulls root cause, corrective action, and OEM guidance together after a failure</li>
        <li><b>Safety hazard prediction</b> — permits, LOTO, hazards, and prior incidents, checked before work starts</li>
        <li><b>Incident similarity search</b> — finds past incidents that match, even in different words</li>
        <li><b>Lessons-learned patterns</b> — spots systemic issues across multiple assets, not just one-offs</li>
      </ul>
    </div>
    <div class="lp-feature-group">
      <h3>Compliance &amp; audit</h3>
      <ul>
        <li><b>Regulatory compliance checking</b> — current practice vs. what the regulation actually requires</li>
        <li><b>Compliance gap tracking</b> — inspection-ready status per asset, at a glance</li>
        <li><b>Contradiction history</b> — a persisted, resolvable audit trail, not just a live check</li>
        <li><b>Audit-ready evidence</b> — every finding traces back to the source document</li>
      </ul>
    </div>
    <div class="lp-feature-group">
      <h3>Access &amp; oversight</h3>
      <ul>
        <li><b>QR asset scanner</b> — scan the tag, land straight on that equipment's full profile</li>
        <li><b>AI insights dashboard</b> — plant-wide priority, risk, and readiness in one screen</li>
        <li><b>Role-based org structure</b> — from Employee to C-suite, with activity tracking that respects the hierarchy</li>
      </ul>
    </div>
  </div>
</section>

<section class="lp-section lp-section-alt" id="how">
  <div class="lp-section-head">
    <div class="lp-eyebrow">THE LIFECYCLE, NOT A TUTORIAL</div>
    <h2>It works the way equipment actually ages</h2>
  </div>
  <div class="lp-lifecycle">
    <div class="lp-lifecycle-stage">
      <span class="lp-stage-tag">INSTALL</span>
      <p>Add the asset, upload its manuals and SOPs. SHRUTI reads them and starts building its profile immediately.</p>
    </div>
    <div class="lp-lifecycle-arrow">→</div>
    <div class="lp-lifecycle-stage">
      <span class="lp-stage-tag">INSPECT</span>
      <p>Every new document gets checked against what's already on file. Disagreements surface right away, not at the next audit.</p>
    </div>
    <div class="lp-lifecycle-arrow">→</div>
    <div class="lp-lifecycle-stage lp-stage-warn">
      <span class="lp-stage-tag">DETECT</span>
      <p>An oil leak, a pressure excursion, a contradiction — flagged with severity, and tied to the exact source documents.</p>
    </div>
    <div class="lp-lifecycle-arrow">→</div>
    <div class="lp-lifecycle-stage">
      <span class="lp-stage-tag">RESOLVE</span>
      <p>Root cause, corrective action, and the compliance record — tracked, and markable as resolved once it's actually fixed.</p>
    </div>
  </div>
</section>

<section class="lp-cta">
  <h2>Every document you already have.<br>One place that actually reads them.</h2>
  <div class="lp-hero-ctas">
    <a href="/signup.php" class="lp-btn lp-btn-primary lp-btn-lg">Get started with an invite code</a>
    <a href="/login.php" class="lp-btn lp-btn-ghost lp-btn-lg">Log in</a>
  </div>
  <p class="lp-cta-note">New here? You need an invite code from HR or your manager — see the <a href="/plant-brain-user-guide.pdf">user guide</a> for how that works.</p>
</section>

<footer class="lp-footer">
  <div><span class="lp-brand-mark">S</span> SHRUTI</div>
  <div class="lp-footer-links">
    <a href="/plant-brain-user-guide.pdf">Download the user guide (PDF)</a>
    <a href="/login.php">Log in</a>
    <a href="/signup.php">Sign up</a>
    <a href="https://github.com/aadarshsenapati/shruti" target="_blank" rel="noopener" aria-label="View source on GitHub" title="View source on GitHub" class="lp-footer-icon" style="display:inline-flex; align-items:center; vertical-align:middle;">
      <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 .5C5.73.5.98 5.24.98 11.52c0 5.02 3.26 9.28 7.78 10.78.57.1.78-.25.78-.55 0-.27-.01-1.16-.02-2.11-3.17.69-3.84-1.34-3.84-1.34-.52-1.32-1.27-1.67-1.27-1.67-1.04-.71.08-.7.08-.7 1.15.08 1.75 1.18 1.75 1.18 1.02 1.75 2.67 1.24 3.32.95.1-.74.4-1.24.72-1.53-2.53-.29-5.19-1.27-5.19-5.63 0-1.24.44-2.26 1.17-3.06-.12-.29-.51-1.45.11-3.02 0 0 .96-.31 3.14 1.17a10.9 10.9 0 0 1 5.72 0c2.18-1.48 3.14-1.17 3.14-1.17.62 1.57.23 2.73.11 3.02.73.8 1.17 1.82 1.17 3.06 0 4.37-2.67 5.34-5.21 5.62.41.36.77 1.06.77 2.14 0 1.55-.01 2.79-.01 3.17 0 .3.2.66.79.55A11.03 11.03 0 0 0 23.02 11.5C23.02 5.24 18.27.5 12 .5Z"/></svg>
    </a>
  </div>
</footer>

<script>
const menuToggle = document.getElementById("menuToggle");
const mobileMenu = document.getElementById("mobileMenu");

menuToggle.addEventListener("click", function () {
    mobileMenu.classList.toggle("active");

    if(mobileMenu.classList.contains("active")){
        menuToggle.innerHTML = "✕";
    }else{
        menuToggle.innerHTML = "☰";
    }
});

document.querySelectorAll("#mobileMenu a").forEach(link=>{
    link.addEventListener("click",function(){
        mobileMenu.classList.remove("active");
        menuToggle.innerHTML="☰";
    });
});
</script>


</body>
</html>