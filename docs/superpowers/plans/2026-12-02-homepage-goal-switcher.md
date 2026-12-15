# Homepage Goal Switcher Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task.

**Goal:** Add an interactive, accessible first-step goal switcher to the public homepage hero.

**Architecture:** Keep all behavior in the welcome page with a local React state and a typed goal configuration. Existing route helpers remain the only navigation integration.

**Tech Stack:** React, TypeScript, Tailwind CSS, Inertia route helpers, Vitest, Testing Library.

**Spec:** `docs/superpowers/specs/2026-12-02-homepage-goal-switcher-design.md`

## Global Constraints
- Registration and solutions routes must continue to use the existing Inertia route helpers.
- The component must expose each goal as a real button with `aria-pressed`.
- Existing public layout and header behavior must remain unchanged.

## Review Focus
- Default state: "Sell more" is selected and the supporting copy identifies lead management.
- Switching goals: the copy and primary CTA update together.
- Registration disabled: the primary CTA uses "Explore solutions" instead of "Get started".
- Keyboard/accessibility: goal controls are ordinary buttons with pressed state.
- Narrow screens: all four choices remain usable without horizontal overflow.

---

### Task 1: Add goal switcher behavior test

**Files:**
- Create: `resources/js/__tests__/pages/welcome.test.tsx`
- Modify: `resources/js/pages/welcome.tsx`

**Interfaces:**
- Consumes: `register()` and `solutions()` route helpers.
- Produces: A local `selectedGoal` state and a goal configuration used by the welcome hero.

- [ ] **Step 1: Write tests for the default copy and goal switching**

Create a test that renders `<Welcome canRegister />`, asserts "Sell more" is pressed and displays "Find, qualify and convert better leads.", then clicks "Organize operations" and asserts the copy becomes "Plan projects, teams and delivery from one shared place." and the primary link text becomes "Explore solutions".

Create a second test that renders `<Welcome canRegister={false} />`, clicks "Sell more", and asserts the primary CTA text is "Explore solutions".

- [ ] **Step 2: Run the test and confirm it fails**

Run: `vp test resources/js/__tests__/pages/welcome.test.tsx`

Expected: FAIL because the goal controls and dynamic copy do not exist.

- [ ] **Step 3: Implement the minimum switcher**

In `resources/js/pages/welcome.tsx`, add a typed local goal configuration for the four exact choices and copy values, with a default `"sell"`. Add state for `selectedGoal`, a small labeled control group below the hero copy, and one dynamic primary CTA:
- Sell more and Get paid faster use "Get started" when registration is available.
- Organize operations and Run payroll use "Explore solutions".
- If registration is unavailable, use "Explore solutions" for every goal.

Keep the existing headline and the existing secondary button behavior when registration is available.

- [ ] **Step 4: Run the welcome test**

Run: `vp test resources/js/__tests__/pages/welcome.test.tsx`

Expected: PASS for default state, switching, and registration-disabled behavior.

- [ ] **Step 5: Run the focused frontend check**

Run: `vp check resources/js/pages/welcome.tsx resources/js/__tests__/pages/welcome.test.tsx`

Expected: PASS with no lint or formatting errors.
