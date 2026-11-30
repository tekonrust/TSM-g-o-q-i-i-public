-- Seed data: roles + two demo accounts + a few tasks.
--   admin@example.com / Admin@12345   (role: admin)
--   user@example.com  / User@12345    (role: user)
-- Change or remove these accounts before deploying anywhere public.

INSERT INTO roles (id, name) VALUES (1, 'admin'), (2, 'user');

INSERT INTO users (id, role_id, name, email, password_hash) VALUES
  (1, 1, 'Ada Admin',  'admin@example.com', '$2y$10$/Qsxmhb2RPsMDqTFf4NvEuaHLZv8r3xIXlqH44LXGM5nsM2Qzqpna'),
  (2, 2, 'Uma User',   'user@example.com',  '$2y$10$6FXD/pRLy3zsI3VPSgaWGuWJhZpPm..ANhZ6Gh1PFEgiUK2FTZw7a');

INSERT INTO tasks (user_id, title, description, status, priority, due_date) VALUES
  (2, 'Draft Q1 onboarding checklist', 'Collect steps from HR and IT into one list.', 'todo',        'medium', DATE_ADD(CURDATE(), INTERVAL 7 DAY)),
  (2, 'Fix broken password reset link', 'Users report the email link 404s.',        'in-progress', 'high',   DATE_ADD(CURDATE(), INTERVAL 1 DAY)),
  (2, 'Tidy up shared drive folders',   NULL,                                         'done',        'low',    NULL),
  (1, 'Review access for new joiners',  'Confirm roles are correct for this month.', 'todo',        'high',   DATE_ADD(CURDATE(), INTERVAL 3 DAY));
