# Homepage Goal Switcher Design

## Intent
Turn the generic public homepage hero into a guided first step so a new visitor can immediately choose the outcome they care about.

## Goals
- Add four accessible goal choices: "Sell more", "Get paid faster", "Organize operations", and "Run payroll".
- Update the hero supporting copy and primary CTA when a goal is selected.
- Preserve the existing registration and solutions routes.
- Keep the change contained to the welcome page.

## Non-goals
- No new backend, analytics, or persistence.
- No redesign of the public header, footer, or highlight section.
- No changes to the authenticated dashboard.

## Approaches
1. **In-page goal switcher (chosen):** A compact segmented control immediately below the hero copy, with state local to the page. It is fast, visible, accessible, and requires no dependencies.
2. Static four-column feature tiles: clearer but more visual weight and less direct to a CTA.
3. A modal questionnaire: too much friction for the first public-page visit.

## Design
The existing hero headline remains unchanged. Below it, replace the static primary/secondary button pair with a small label ("What do you want to get moving?"), four text buttons, and one dynamic primary CTA plus the existing "Explore solutions" secondary CTA.

The default selection is "Sell more". Each selection maps to:
- Sell more: "Find, qualify and convert better leads." -> Register
- Get paid faster: "Send invoices, track payments and close the books faster." -> Register
- Organize operations: "Plan projects, teams and delivery from one shared place." -> Explore solutions
- Run payroll: "Manage staff, leave and statutory payroll with less admin." -> Explore solutions

Selections use real buttons and `aria-pressed`, and the dynamic copy is announced by the UI without moving focus. If registration is disabled, the default primary CTA remains "Explore solutions".
