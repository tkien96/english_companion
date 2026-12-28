---
name: English Companion
description: Không gian luyện nghe dành cho người đi làm
colors:
  primary: "#14634f"
  canvas: "#f5f6f1"
  surface: "#ffffff"
  text: "#182923"
  muted: "#53665d"
  forest: "#143e33"
  dark-canvas: "#121d19"
  dark-text: "#ecf4ee"
  signal: "#a5e8c7"
  resume-action: "#d0f1dd"
  resume-action-ink: "#173b2e"
typography:
  body:
    fontFamily: "Segoe UI, system-ui, sans-serif"
    fontSize: "15px"
    lineHeight: 1.55
  heading:
    fontFamily: "Segoe UI, system-ui, sans-serif"
    fontSize: "clamp(1.7rem, 3vw, 2.25rem)"
    lineHeight: 1.25
  section:
    fontSize: "1.18rem"
  metadata:
    fontSize: ".875rem"
  caption:
    fontSize: ".8rem"
  resume:
    fontSize: "clamp(1.27rem, 2vw, 1.7rem)"
  goal:
    fontSize: "2.3rem"
  goal-mobile:
    fontSize: "1.85rem"
spacing:
  compact: "8px"
  control: "12px"
  section: "24px"
rounded:
  control: "7px"
  panel: "13px"
---

# Design

<!-- impeccable:design-map -->
Name: English Companion
Colors: primary #14634f, canvas #f5f6f1, surface #ffffff, text #182923, muted #53665d, forest #143e33, dark-canvas #121d19, dark-text #ecf4ee, signal #a5e8c7, resume-action #d0f1dd, resume-action-ink #173b2e
Fonts: Segoe UI (body, heading)
Type sizes: body 15px, heading clamp(1.7rem, 3vw, 2.25rem), section 1.18rem, metadata .875rem, caption .8rem, resume clamp(1.27rem, 2vw, 1.7rem), goal 2.3rem, goal-mobile 1.85rem
Spacing: compact 8px, control 12px, section 24px
Radius: control 7px, panel 13px
## Components

Use the shared sidebar, player and dashboard partials in resources/views/learning. Use page-head and section-head for hierarchy, flash for form feedback, and list-row and filter-bar for lists. See the full design for dialog, queue and transcript behavior.
Map: public/companion.css
Map: resources/views/learning
Full: .impeccable/design-full.md (read a section when you need its detail)
