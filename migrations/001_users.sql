--
--  Users
-- ------
-- The base of the users: the id, which the roles of user_roles refer to, the name the permission administration
-- shows and the email, which every kind of sign-in may know (NULL when it does not; UNIQUE allows several NULLs).
-- The sign-in of the project adds its own columns to this table (e.g. a password hash, or the id of an identity
-- provider), so its migrations run after these. 255 characters fit the names of identity providers and 254 every
-- email address; a sign-in may allow less in its forms.
CREATE TABLE users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(255) NOT NULL,
    email VARCHAR(254) NULL,
    CONSTRAINT uq_users_email UNIQUE (email)
)
    ENGINE = InnoDB
    DEFAULT CHARSET = utf8mb4
    COLLATE = utf8mb4_unicode_ci;
