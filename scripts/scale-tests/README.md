# Scale Tests — k6

Load testing scripts for SimpleAI performance-sensitive endpoints.

See [scale-testing skill](../../.github/skills/scale-testing/SKILL.md) for full guidance.

## Quick Start

```bash
# 1. SSH to dev server
ssh -i "C:\Users\$env:USERNAME\.ssh\id_ed25519" simpleai-dev@188.191.147.62

# 2. Set env vars (one-time per shell session)
cd /home/simpleai-dev/htdocs/dev.simpleai.co.il
source scripts/scale-tests/.env  # create from .env.example

# 3. Run a test
k6 run --vus 10 --duration 30s scripts/scale-tests/upload-image.js
```

## Available Tests

| Script                    | Endpoint                            | Purpose                               |
| ------------------------- | ----------------------------------- | ------------------------------------- |
| `upload-image.js`         | `POST /api/sync/issues/upload-image` | Issue image upload (multipart binary) |
| `export-reports-excel.js` | `POST /api/report-exports/excel`    | Multi-report XLSX generation          |

## Adding a New Test

Copy a template from the [skill](../../.github/skills/scale-testing/SKILL.md#templates), put it here, and document it in the table above.

## Fixtures

Sample files in `_fixtures/` are kept under 500KB. Generate a sample JPEG with:

```bash
# On dev server (requires ImageMagick)
convert -size 1600x1200 xc:gray -quality 82 _fixtures/sample-1600.jpg
```
