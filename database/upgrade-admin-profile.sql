USE auraliya_luxe;

ALTER TABLE admin_users
    ADD COLUMN profile_image_path VARCHAR(500) NULL AFTER password_hash;
