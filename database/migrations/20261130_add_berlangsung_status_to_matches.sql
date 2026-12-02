ALTER TABLE group_matches
    MODIFY COLUMN status ENUM('Belum', 'Berlangsung', 'Selesai') DEFAULT 'Belum';

ALTER TABLE knockout_matches
    MODIFY COLUMN status ENUM('Belum', 'Berlangsung', 'Selesai') DEFAULT 'Belum';
