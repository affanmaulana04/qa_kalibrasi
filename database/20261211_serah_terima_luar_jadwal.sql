-- Run once before deploying the outside-schedule handover feature.
ALTER TABLE qa_st_dokumen
    ADD COLUMN IF NOT EXISTS alasan_luar_jadwal TEXT NULL;
