# Database seeders

## Production seed

`seed.sql` inserts only the five standard payment methods (PRD Part 10).
It does **not** create any admin, agent, user, number, or SMS record, and it
does not set any default password.

## First Super Admin (production)

Create the first Super Admin manually over a secure connection, choosing your
own strong password. Example (run once, replace the placeholders):

```sql
INSERT INTO admins (name, email, password_hash, status)
VALUES ('Super Admin', 'admin@example.com', '<bcrypt-hash>', 'active');
```

Generate the bcrypt hash locally, for example with PHP:
`php -r "echo password_hash('YOUR_STRONG_PASSWORD', PASSWORD_BCRYPT), PHP_EOL;"`

Never commit the real password or hash to Git.

## Local test seed

`local_test_seed.sql` creates test-only accounts for a **local** database.
Never run it against a production database. The test passwords/keys are
documented inside that file and are for local testing only.
