import {
  useCallback,
  useEffect,
  useMemo,
  useState,
  createContext,
  useContext,
  type ReactNode,
} from 'react';
import { Outlet, useNavigate } from 'react-router-dom';
import { boardApi, type Board, type CreateBoardInput } from '../../../entities/board';
import type { User } from '../../../entities/user';
import { CreateBoardDialog } from '../../../features/create-board';
import { ApiError } from '../../../shared/api';
import { Sidebar } from './sidebar';

interface WorkspaceContextValue {
  boards: Board[];
  boardsLoading: boolean;
  boardError: string | null;
  refreshBoards: () => Promise<void>;
  openCreateBoard: () => void;
}

const WorkspaceContext = createContext<WorkspaceContextValue | null>(null);

interface WorkspaceShellProps {
  user: User;
  onLogout: () => Promise<void>;
}

export function WorkspaceShell({ user, onLogout }: WorkspaceShellProps) {
  const navigate = useNavigate();
  const [boards, setBoards] = useState<Board[]>([]);
  const [boardsLoading, setBoardsLoading] = useState(true);
  const [boardError, setBoardError] = useState<string | null>(null);
  const [createBoardOpen, setCreateBoardOpen] = useState(false);

  const refreshBoards = useCallback(async () => {
    setBoardsLoading(true);
    setBoardError(null);
    try {
      setBoards(await boardApi.list());
    } catch (cause) {
      setBoardError(
        cause instanceof ApiError ? cause.message : 'Не удалось загрузить список досок.',
      );
    } finally {
      setBoardsLoading(false);
    }
  }, []);

  useEffect(() => {
    void refreshBoards();
  }, [refreshBoards]);

  const createBoard = useCallback(
    async (input: CreateBoardInput) => {
      const board = await boardApi.create(input);
      await refreshBoards();
      setCreateBoardOpen(false);
      navigate(`/boards/${board.id}`);
    },
    [navigate, refreshBoards],
  );

  const contextValue = useMemo<WorkspaceContextValue>(
    () => ({
      boards,
      boardsLoading,
      boardError,
      refreshBoards,
      openCreateBoard: () => setCreateBoardOpen(true),
    }),
    [boardError, boards, boardsLoading, refreshBoards],
  );

  return (
    <WorkspaceContext.Provider value={contextValue}>
      <div className="app-shell">
        <Sidebar
          boards={boards}
          boardsLoading={boardsLoading}
          onCreateBoard={() => setCreateBoardOpen(true)}
          onLogout={onLogout}
          user={user}
        />
        <main className="workspace-main">
          <Outlet />
        </main>
      </div>
      <CreateBoardDialog
        onClose={() => setCreateBoardOpen(false)}
        onCreate={createBoard}
        open={createBoardOpen}
      />
    </WorkspaceContext.Provider>
  );
}

export function useWorkspace(): WorkspaceContextValue {
  const context = useContext(WorkspaceContext);
  if (!context) throw new Error('useWorkspace must be used inside WorkspaceShell.');
  return context;
}

export function WorkspaceFrame({ children }: { children: ReactNode }) {
  return <div className="workspace-content">{children}</div>;
}
