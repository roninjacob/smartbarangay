# SmartBarangay redesign: design directions (Prompt 06A-1)

> **Decision (06A-2):** the team chose **Direction D, "Warm Civic"** (`direction-d.html`): Warm Barangay
> shapes and motion with the Civic Calm palette, set in Plus Jakarta Sans, and **logo option 1, "Bahay
> Check"**. Both are now implemented in the application (see `docs/ARCHITECTURE.md`, "UI foundation").
> Directions A–C are kept for reference only.

Design exploration only. Nothing here is used by the application; these are static mockups for the
team to choose a direction and a logo before the redesign starts.

## How to open

Open `docs/design/index.html` directly in a browser (double-click it, or drag it into a browser window).
Every page is self-contained: inline CSS, inline SVG and a little inline JavaScript, no internet access,
no CDN, no build step. XAMPP's Apache does not serve the `docs/` folder, so open the files from disk.

| File | What it shows |
| --- | --- |
| `index.html` | Overview with links to everything below |
| `logos.html` | Three logo options: full logo, 192 px and 32 px icons, light and dark backgrounds, one color |
| `direction-a.html` | Direction A, Civic Calm |
| `direction-b.html` | Direction B, Warm Barangay |
| `direction-c.html` | Direction C, Modern Dashboard |
| `direction-d.html` | Direction D, Warm Civic (chosen) |

Each direction page has the same sections:

1. Admin dashboard at 1440 px
2. Admin request details at 1440 px
3. Reports at 1440 px
4. Resident on phone at 390 px (Home and "choose schedule")
5. Components
6. Tokens for light and dark mode

Use the **Dark mode** button at the top of a direction page to switch every screen. **Replay motion**
runs the entrance, count-up, chart and toast animations again. With "reduce motion" turned on in the
operating system, all animation and transitions are off.

## What each direction prioritizes

- **A · Civic Calm:** trust and formality. Deep blue with a little gold, serif headings, lots of white
  space and soft rounded cards. Calm, slow motion. Closest to the current brand, so it is the safest
  change.
- **B · Warm Barangay:** friendliness. Warm off-white, Batangas green and teal, pill-shaped buttons and
  small illustrations (home, sea, sun). Built for residents who rarely use web apps.
- **C · Modern Dashboard:** speed of scanning for the admin. Navy sidebar in both themes, crisp
  borders, big tabular numbers, sparklines and quick, precise motion.

## Shared rules (all directions)

- The same four screens use the same synthetic sample data, with Filipino names and no real residents.
- They show only real SmartBarangay content:
  - the attention items;
  - the status flow Pending → Under Review → Approved → Ready for Pickup → Completed (and Rejected,
    Cancelled);
  - the pickup checklist (Scan QR & check in → Record payment → Print certificate → Mark as completed);
  - Morning and Afternoon sessions;
  - the calendar statuses Available, Few left, Full and Closed.
- Accessibility:
  - Every text color pair passes WCAG AA (4.5:1) in both themes, and chart colors reach 3:1 against
    the card. The generator checked this before writing the files.
  - A status is never shown by color alone: it always has a word and an icon.
  - Focus rings are visible.
- Chart titles state the takeaway ("November was the busiest month: 51 requests"). The charts are drawn
  as inline SVG in the style a Chart.js version would have.
- Every direction uses logo option 1 as a placeholder.

## Not included

These are left for later prompts:

- login, register and landing pages (only the logo applies to them);
- final illustrations;
- the logo wordmark converted to outlines;
- any code in the application.
