# Sprint 08.6 — Intelligent matching
- Vendor → Product matching: enter brand, model and exact variant label; exact normalized matches offer a shortcut to the existing offer editor. Otherwise submit a review request.
- Admin → Product matching: approve against an existing published master variant with matching normalized brand and label, or reject. For a genuinely new product, create the master in Products first. Approval does not create an offer; vendor enters price, stock and URL separately.
- Admin product creation checks same-brand/category names for possible duplicates; explicit distinct-model confirmation overrides the warning. No automatic merge. Matching is heuristic and not a guarantee of identity; admin must verify model and specs.
- Existing store offers, checkout and merge workflow retained. Apply migration after backup. New labels are English fallback.
- Validation: existing 11 Node tests, PHP syntax, three standalone matcher checks and JSX parsing. Docker/database/browser integration not run.
