ALTER TABLE documents ADD COLUMN publish_at TEXT NULL;

ALTER TABLE documents ADD COLUMN public_id TEXT NULL;

CREATE UNIQUE INDEX idx_documents_public_id
ON documents(public_id);

CREATE INDEX idx_documents_title
ON documents(title);