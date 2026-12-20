# Umysly statistics redesign plan

This file records the decisions made in the chat so another AI can continue
the work without having to reconstruct the conversation.

## Purpose

Create a clear, interactive statistics page for the parish administrator.
The page should be primarily a **financial and operational overview** of
historical Mass intentions and general intentions.

The page is currently for the **admin console only**. It is not a public
website page.

## Current placeholder

The local visual prototype is:

- [statistics-placeholder.html](./statistics-placeholder.html)

It contains dummy data and is intentionally not connected to WordPress or
the plugin database. It is a visual and interaction prototype only.

The placeholder demonstrates:

- period selection
- automatic period application
- three primary statistic cards
- monthly donation chart
- general-intention monthly chart
- interactive comparison panel
- general-intention waiting-time ranges
- monthly table
- data-quality table
- responsive layout

## Decisions made in the chat

### Period selection

The administrator can choose one period:

- last 365 days
- a specific year
- all years
- a custom date range

The period selection is applied immediately. There is no `Apply` button.

The exact definition of the 365-day window is approximate and does not need
to be exact to the day.

### Comparison

There is no `Compare with` control. The page shows only the selected period.

### Export

There is no CSV export button in the prototype.

### Historical Masses

Every historical Mass in the existing data has an intention. Therefore,
there is no useful chart showing how many Masses had intentions.

The intended definition of a completed Mass is:

- its date and time have already passed, and
- it has an intention.

The current plugin stores Mass date/time and intention but does not have a
separate `served` status. This definition should be implemented in the
statistics calculation.

Future Masses must not appear in historical statistics.

### Primary cards

The first row contains exactly three primary elements:

1. **Odslúžené úmysly** — completed intentions
2. **Súčet milodarov** — total donations
3. **Priemerný milodar** — average known donation

Each element must show:

- total
- calendar / regular-Mass portion
- general-intention portion

The first card also displays `Zapisované úmysly` as supplementary
information.

The prototype uses these dummy values:

- completed intentions: 760 total
  - calendar: 612
  - general: 148
- total donations: 12,460 EUR
  - calendar: 9,840 EUR
  - general: 2,620 EUR
- average donation: 21.33 EUR
  - calendar: 21.25 EUR
  - general: 21.65 EUR

These values are only visual dummy data.

### Donation semantics

The historical data uses an empty donation field to mean that the value is
unknown. It must not be treated as zero.

An explicit `0` means 0 EUR.

The average donation must be calculated only from known donation values.
The UI should state that it excludes unknown values.

The total donation should show known values only, while separately reporting
the number of unknown donation values. The UI should not silently turn an
unknown value into zero.

Future records may have an empty donation field because the donation has not
been entered yet. Historical empty values are unknown, not necessarily zero.

### General intentions

Each general intention is served once.

General intentions are a separate category and are not added to the count of
calendar/regular Masses.

The statistics must include:

- number of served general intentions
- number of waiting general intentions
- donations from served general intentions
- average waiting time from receiving to serving
- general intentions by month
- received, served, and waiting counts by month

The average waiting time is calculated from `received_date` to
`served_date`, in whole days.

### Repeated intentions

The page does not need a chart of repeated intentions.

### Mass times

The page does not need a chart showing Mass times.

### Liturgical and calendar comparison

The comparison panel is interactive. It should allow changing both:

- comparison dimension
- displayed metric

The comparison dimension can be:

- day of the week
- liturgical season
- level of celebration
- specific feast

The comparison should not be a fixed set of separate filters. It should be
one interactive comparison component.

The requested metric options are:

- number of completed Masses
- donation total
- average known donation
- completed general intentions

The placeholder currently demonstrates day-of-week, liturgical-season,
celebration-level and feast data.

### Liturgical data available in the plugin

The plugin stores:

- `celebration_type`
- `celebration_name`

The allowed celebration types are:

- `slávnosť`
- `sviatok`
- `spomienka`

A normal day has an empty celebration type.

The plugin does not currently store a liturgical season directly. A season
such as Advent, Christmas, Lent, Easter or Ordinary Time must be derived
from the date or from an existing calendar source.

The database also stores the weekday indirectly through the date, and the
plugin computes weekdays from dates.

### Priests

Priest information is stored in the database:

- `priest` for calendar Masses
- `served_by` for general intentions

It should not be public. For this phase, priest data belongs only to the
admin view.

### Page location and visibility

The statistics are only in the password-protected admin console.

The page should be usable by the parish administrator, not presented as a
public statistical report.

## Required statistics

### Main statistics

- average donation for the selected period
- total donations for the selected period
- completed intentions for the selected period
- donations by month
- average waiting time for general intentions
- general intentions by month

### Additional useful breakdowns

- calendar / regular-Mass donations
- general-intention donations
- known and unknown donation counts
- explicit zero-donation count
- received general intentions by month
- served general intentions by month
- waiting general intentions at month end
- waiting-time ranges
- completed Masses by weekday
- completed Masses by liturgical season
- completed Masses by celebration level
- completed Masses by specific feast

## Placeholder layout

The prototype layout is intentionally close to the example image supplied
in the chat:

- left navigation
- page title and short subtitle
- period toolbar
- three primary cards
- monthly chart area
- general-intention chart area
- interactive comparison panel
- waiting-time panel
- monthly table
- data-quality table

The placeholder uses local CSS and JavaScript. It has no external
dependencies.

## Data and calculation rules for implementation

1. Filter by the selected period before calculating every metric.
2. Exclude future Masses.
3. Include a current-day Mass only after its time has passed.
4. Count a completed intention only when date/time has passed and intention
   text is not empty.
5. Keep calendar and general intentions separate in counts and totals.
6. Treat empty historical donation fields as unknown.
7. Treat explicit `0` as zero EUR.
8. Calculate average donation only from known values.
9. Report unknown donation count separately.
10. Calculate general-intention waiting time in whole days.
11. Show the current month as incomplete or in progress if necessary.
12. Do not show future months as historical data.

## Implementation sequence

### Phase 1

- replace dummy values with server-generated statistics
- implement period selection
- implement the three primary cards
- implement monthly donation chart
- implement general-intention monthly chart
- implement monthly table

### Phase 2

- implement interactive comparison component
- derive liturgical seasons
- implement celebration-level comparison
- implement specific-feast comparison
- implement waiting-time ranges

### Phase 3

- add data-quality warnings
- add current-period explanatory text
- add accessibility improvements
- test with real WordPress data

## Open items to confirm before implementation

The following details are not yet fully specified:

- the exact database/API shape for liturgical-season derivation
- whether the 365-day window is calendar-relative or rolling by exact
  milliseconds
- how to display unknown donation values in the monthly table
- whether waiting-time ranges should be calculated for the selected period
  or for all currently waiting intentions
- whether the current-day rule should use the site's configured timezone

These items can be decided during implementation without changing the
overall layout.

## Notes for the next AI

- Read this file and the placeholder before changing the plugin.
- Preserve the existing plugin's data contract and database schema unless a
  change is explicitly approved.
- Keep the current admin-console style and WordPress/PHP compatibility.
- Do not introduce external JavaScript libraries beyond what the plugin
  already uses.
- Validate calculations with focused PHP tests.
- The placeholder is a visual reference, not production code.
