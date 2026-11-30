import { isOverdue, isValidDate, validateRegistration, validateTask } from './validation.js';

describe('validateTask', () => {
  it('requires a title', () => {
    expect(validateTask({ title: '   ' })).toEqual({ title: 'Title is required.' });
  });

  it('accepts a minimal valid task', () => {
    expect(validateTask({ title: 'Ship it', description: '', due_date: '' })).toEqual({});
  });

  it('rejects impossible dates', () => {
    expect(validateTask({ title: 'x', due_date: '2026-02-30' }).due_date).toBeDefined();
  });
});

describe('validateRegistration', () => {
  it('requires a letter and a number in the password', () => {
    expect(validateRegistration({ name: 'A', email: 'a@b.co', password: 'abcdefgh' }).password).toBeDefined();
    expect(validateRegistration({ name: 'A', email: 'a@b.co', password: 'abcdefg1' })).toEqual({});
  });
});

describe('dates', () => {
  it('validates calendar dates', () => {
    expect(isValidDate('2028-02-29')).toBe(true);
    expect(isValidDate('2027-02-29')).toBe(false);
  });

  it('marks unfinished past-due tasks as overdue only', () => {
    const today = new Date('2026-06-15T12:00:00');
    expect(isOverdue({ due_date: '2026-06-14', status: 'todo' }, today)).toBe(true);
    expect(isOverdue({ due_date: '2026-06-14', status: 'done' }, today)).toBe(false);
    expect(isOverdue({ due_date: '2026-06-15', status: 'todo' }, today)).toBe(false);
  });
});
