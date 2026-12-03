-- Must join (Pro): viewers join this channel before they get the files.
-- {"id": -100..., "title": "...", "url": "https://t.me/..."} or NULL
ALTER TABLE links ADD COLUMN IF NOT EXISTS must_join JSONB;
