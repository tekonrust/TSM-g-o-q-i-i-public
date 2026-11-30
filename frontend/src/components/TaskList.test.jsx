import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import TaskList from './TaskList.jsx';

const task = {
  id: 1,
  title: 'Renew certificate',
  description: 'Expires soon',
  status: 'todo',
  priority: 'high',
  due_date: '2000-01-01',
  user_id: 2,
  owner: { id: 2, name: 'Uma User', email: 'user@example.com' },
};

function setup(props = {}) {
  const handlers = { onStatusChange: vi.fn(), onEdit: vi.fn(), onDelete: vi.fn() };
  render(<TaskList tasks={[task]} showOwner={false} busyId={null} {...handlers} {...props} />);
  return handlers;
}

describe('TaskList', () => {
  it('shows priority, overdue state and hides owner for regular users', () => {
    setup();
    expect(screen.getByText('High priority')).toBeInTheDocument();
    expect(screen.getByText(/Overdue/)).toBeInTheDocument();
    expect(screen.queryByText(/Owner:/)).not.toBeInTheDocument();
  });

  it('shows the owner in the admin view', () => {
    setup({ showOwner: true });
    expect(screen.getByText('Owner: Uma User')).toBeInTheDocument();
  });

  it('moves a task by clicking a status step', async () => {
    const { onStatusChange } = setup();
    expect(screen.getByRole('button', { name: 'To do' })).toHaveAttribute('aria-pressed', 'true');
    await userEvent.click(screen.getByRole('button', { name: 'In progress' }));
    expect(onStatusChange).toHaveBeenCalledWith(task, 'in-progress');
  });

  it('wires up edit and delete', async () => {
    const { onEdit, onDelete } = setup();
    await userEvent.click(screen.getByRole('button', { name: 'Edit' }));
    await userEvent.click(screen.getByRole('button', { name: 'Delete' }));
    expect(onEdit).toHaveBeenCalledWith(task);
    expect(onDelete).toHaveBeenCalledWith(task);
  });
});
