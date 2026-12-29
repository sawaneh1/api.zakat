# 7. Lessons & FAQ — Zakat education content

MyZakat ships an **education module** so the apps can teach users everything they
need to know about Zakat. Admins author **lessons** (articles) and **FAQs**
(question/answer pairs); the web and mobile apps display them.

- **Admins** create/edit/publish lessons under `/admin/lessons` (super_admin only).
- **Clients** read published content under `/lessons`, `/lessons/{slug}`, `/faqs`.

Starter content (6 lessons + 15 FAQs covering the basics, Nisab, calculation,
recipients, livestock, and crops) is seeded, so there is real content to display
immediately.

---

## Concepts

### Lesson

An article about a Zakat topic.

| Field | Type | Notes |
|-------|------|-------|
| id | uuid | |
| title | string | |
| slug | string, unique | URL-friendly id (e.g. `understanding-nisab`); auto-generated from the title if omitted |
| category | enum | `basics`, `nisab`, `calculation`, `livestock`, `agriculture`, `recipients`, `general`, `other` |
| excerpt | string, nullable | short summary for list screens |
| body | markdown | the main content |
| notes | markdown, nullable | extra notes / references |
| is_published | bool | drafts are hidden from the public API |
| position | int | manual ordering (ascending) |
| published_at | timestamp, nullable | set the first time it is published |
| faqs | array | this lesson's Q&A entries |

### FAQ

A question/answer pair. It can belong to a lesson **or** be standalone
(`lesson_id: null`) to power a general FAQ screen.

| Field | Type | Notes |
|-------|------|-------|
| id | uuid | |
| lesson_id | uuid, nullable | null = standalone/general FAQ |
| question | string | |
| answer | markdown | |
| is_published | bool | |
| position | int | ordering |

> **Rendering tip:** `body`, `notes`, and `answer` are authored as **Markdown**.
> Render them with your Markdown renderer of choice (sanitise before displaying).

---

## For client apps (web & mobile)

### List lessons — `GET /lessons`

Returns published lessons in a lightweight **summary** shape (no `body`), ideal for
a "Learn about Zakat" index. Filter by topic with `?category=nisab`.

```json
{
  "data": [
    {
      "id": "019f63…",
      "title": "Understanding the Nisab",
      "slug": "understanding-nisab",
      "category": "nisab",
      "excerpt": "The Nisab is the minimum wealth you must own before Zakat becomes due.",
      "is_published": true,
      "position": 1,
      "published_at": "2026-07-15T00:00:00.000000Z"
    }
  ],
  "links": { "…": "…" },
  "meta": { "…": "…" }
}
```

### Read a lesson — `GET /lessons/{slug}`

Full lesson (with `body`, `notes`) plus its published `faqs[]`. **404** if the
lesson is a draft.

```json
{
  "data": {
    "id": "019f63…",
    "title": "Understanding the Nisab",
    "slug": "understanding-nisab",
    "category": "nisab",
    "excerpt": "…",
    "body": "The **Nisab** is the minimum amount of wealth…",
    "notes": null,
    "is_published": true,
    "position": 1,
    "published_at": "2026-07-15T00:00:00.000000Z",
    "faqs": [
      { "id": "…", "lesson_id": "019f63…", "question": "Gold or silver Nisab — which is used?", "answer": "MyZakat uses the lower of the two…", "is_published": true, "position": 0 }
    ],
    "created_at": "…",
    "updated_at": "…"
  }
}
```

### General FAQ screen — `GET /faqs`

Every published FAQ (standalone ones + those from published lessons), for a single
"Frequently Asked Questions" page.

```json
{
  "data": [
    { "id": "…", "lesson_id": null, "question": "Do I need an account to pay Zakat?", "answer": "No. You can calculate and give as a guest…", "is_published": true, "position": 0 }
  ],
  "meta": { "…": "…" }
}
```

**Suggested UX:** a "Learn" tab listing lessons by category, a lesson detail view
rendering the Markdown body with an expandable FAQ accordion at the bottom, and a
separate "FAQ" screen backed by `GET /faqs`.

---

## For the admin panel

All of these require a `super_admin` token.

### Create — `POST /admin/lessons`

```json
{
  "title": "Understanding the Nisab",
  "category": "nisab",
  "excerpt": "The threshold that makes Zakat due.",
  "body": "The **Nisab** is the minimum wealth…",
  "notes": "Based on 87.48g gold / 612.36g silver.",
  "is_published": true,
  "position": 1,
  "faqs": [
    { "question": "What is the Nisab?", "answer": "The minimum threshold of wealth." },
    { "question": "Gold or silver?", "answer": "The lower of the two values." }
  ]
}
```

- `slug` is optional — generated from the title and made unique
  (`understanding-nisab`, then `-2`, `-3`, …). Send your own `slug` to control it.
- Omit `is_published` (or set `false`) to save a **draft**; publish later by
  `PATCH`ing `is_published: true`.

### Update — `PATCH /admin/lessons/{id}`

Send only the fields you want to change. **Important:** if you include a `faqs[]`
array it **replaces** the lesson's entire FAQ set (delete-and-recreate). Omit
`faqs` to leave them untouched. The slug changes **only** if you send a new `slug`.

### List / read / delete

- `GET /admin/lessons` — all lessons including drafts (summary shape).
- `GET /admin/lessons/{id}` — one lesson with all FAQs (published or not).
- `DELETE /admin/lessons/{id}` — deletes the lesson; FAQs cascade.

---

## Notes for implementers

- **Ordering** is by `position` ascending, then newest `published_at`. Give the
  admin a drag-to-reorder UI that writes `position`.
- **Standalone FAQs** (not tied to a lesson) are currently created via the seeder;
  the admin lesson endpoints manage lesson-attached FAQs. If you need admin CRUD
  for standalone FAQs later, it is a small addition on the same `lesson_faqs`
  table (`lesson_id = null`).
- Content is **Markdown** — keep the same renderer across web and mobile so lessons
  look consistent.
