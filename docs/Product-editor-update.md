# Product editor update
- Brand dropdown uses distinct existing catalog brands; Add new brand saves a new name with the product.
- Select store saves the primary store association, visible in the product list. Offers remain independent and can contain prices for multiple stores.
- New products require a photo in the admin form; edits retain the existing image unless a replacement is selected. JPG/PNG/WebP, up to 5 MB. Uploaded files persist in the Docker uploads volume.
- Upgrade existing installation by copying the updated files over the project (preserve .env), then run `docker compose up -d --build`. Migration runs on API startup. Do not delete volumes.
- Existing products have no primary store until assigned. Existing image paths remain supported.
