---
name: landing-ui-craft
description: >-
  Editorial and cinematic UI/UX craft for public marketing and landing pages
  inside LandingLayout (Welcome, Pricing, Use Cases, Integrations, FAQ,
  Contact). Use when designing, building, or redesigning public-facing
  marketing pages to create memorable visual pacing, strong storytelling,
  conversion-focused composition, and anti-template craft while preserving
  AYDRA white-label branding, dark/light mode, SEO, and Arabic RTL support.
---

# Landing & Marketing UI Craft (Public Surfaces)

Design public-facing pages (`LandingLayout`, `Welcome.jsx`, Pricing, Use Cases, Integrations, FAQ, Contact) with **editorial clarity and cinematic pacing**—memorable, high-craft, and free of generic AI-template clichés. For internal dashboard screens, use `crm-ui-craft` instead.

---

## 1. Storyboard Before Coding (Pacing & Composition)

Before writing JSX for a landing page or major marketing section, map the page as a deliberate visual sequence rather than a flat stack of identical 3-column cards:

1. **Opening Frame (Hero):**
   - One sharp, outcome-driven headline (max ~10–12 words), one crisp value-proposition subheadline, one unmistakable primary CTA + one low-friction secondary CTA (e.g., demo/pricing).
   - Pair with a **domain-authentic product visual** (real CRM inbox/pipeline composition, interactive preview, or structured UI frame)—never generic stock illustrations or abstract purple blobs.
2. **Rhythm & Contrast Across Sections:**
   - Alternate section density, layout geometry, and surface contrast (e.g., bold hero → trust/metrics strip → asymmetric feature showcase → bento/workflow narrative → interactive comparison/pricing → crisp FAQ → high-contrast closing CTA).
   - Never repeat the exact same 3-card grid back-to-back.
   - Give sections generous breathing room (`py-16 sm:py-24`) and clear typographic scale (`tracking-tight` display headings, readable `max-w-2xl` prose line lengths).
3. **Domain-Native Visual Proof:**
   - Show concrete CRM workflows (WhatsApp/Instagram/Messenger unified inbox, AI replies, lead pipeline, broadcast campaigns, team SLA) so visitors immediately understand *what the product actually does*.

---

## 2. Project Integration Rules (Must Preserve)

- **Layout & SEO:** Wrap pages in `LandingLayout` and render `SeoHead` with proper localized title/description metadata.
- **Dynamic White-Label Branding:**
  - Read brand identity via `useBranding()` (`appName`, `logoUrl`) and configurable CTA/copy overrides from `page.props.landing` where applicable. Never hardcode a static brand name or `VITE_APP_NAME`.
  - Anchor accents to runtime CSS tokens (`brand-*`, `on-brand`, `secondary-*`, `surface`, `surface-subtle`, `neutral-*`) so admin-configured brand colors still look cohesive across light and dark modes.
  - Note: `LandingLayout`'s header and footer are intentionally dark; ensure seamless visual handoff from the dark navbar into the hero section.
- **Fonts & Multi-Language RTL:**
  - Rely on the project's self-hosted `BDO Grotesk` (Latin) and Arabic/Bangla stacks configured in `resources/css/app.css`—do not inject external Google Font `<link>` tags.
  - Translate all visible copy via `t('...')` in both `resources/js/locales/en.json` and `resources/js/locales/ar.json`.
  - Design hero grids, directional arrows, timelines, and mockups to mirror cleanly in Arabic (`rtl:rotate-180`, logical `ms-*`/`me-*`/`text-start`).

---

## 3. Motion, Performance & Micro-Interactions

- **Intentional, Restraint-First Motion:**
  - Favor crisp CSS transitions (`duration-150`/`duration-250`, `ease-smooth`) for hover lifts, active tab indicators, accordion reveals, and subtle focus states.
  - Respect `motion-reduce:transition-none motion-reduce:transform-none` (`prefers-reduced-motion`) on every animated element.
- **No Heavy Runtime Bloat:**
  - Do not add heavy animation/WebGL packages (`three`, `gsap`, `framer-motion`) without explicit approval; achieve high-craft polish with Tailwind CSS, SVG, and lightweight React state.
- **Fast First Paint:**
  - Keep hero visuals crisp, lazy-load below-the-fold heavy images, and avoid layout shifts (explicit dimensions/aspect ratios).

---

## 4. Anti-Template ("Anti-Slop") Review Checklist

Before finishing any landing or marketing page, critically inspect against these failure modes:
- [ ] **Not generic AI SaaS slop:** No cliché purple-blue gradients, no meaningless glowing orbs, no repetitive 3-icon-cards-per-section monotony, no buzzword filler copy.
- [ ] **Clear visual focal point above the fold:** Headline, value prop, CTA, and product visual fit harmoniously on both desktop (`1440px`/`1280px`) and mobile (`390px`).
- [ ] **Contrast & Dark Mode:** High WCAG contrast in both light and dark modes, including text on `bg-brand-*` buttons (`text-on-brand` where needed).
- [ ] **RTL & Arabic typography:** Arabic headlines and badges do not clip, wrap awkwardly, or point arrows in the wrong direction.
- [ ] **Conversion clarity:** Every CTA links to a valid route (`route('login')`, `route('register')`, `/pricing`, etc.) or respects `page.props.landing` CTA settings.
