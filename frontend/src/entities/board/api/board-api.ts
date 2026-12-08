import { apiRequest } from '../../../shared/api';
import type {
  Board,
  BoardCard,
  BoardColumn,
  BoardWithColumns,
  CreateBoardInput,
  CreateCardInput,
  CreateColumnInput,
  UpdateCardInput,
} from '../model/types';

export const boardApi = {
  async list(): Promise<Board[]> {
    const result = await apiRequest<{ boards: Board[] }>('/api/boards');
    return result.boards;
  },

  async get(boardId: number): Promise<BoardWithColumns> {
    const result = await apiRequest<{ board: BoardWithColumns }>(`/api/boards/${boardId}`);
    return result.board;
  },

  async create(input: CreateBoardInput): Promise<Board> {
    const result = await apiRequest<{ board: Board }>('/api/boards', {
      method: 'POST',
      body: input,
    });
    return result.board;
  },

  async update(boardId: number, input: Partial<CreateBoardInput>): Promise<Board> {
    const result = await apiRequest<{ board: Board }>(`/api/boards/${boardId}`, {
      method: 'PATCH',
      body: input,
    });
    return result.board;
  },

  delete: (boardId: number) => apiRequest<void>(`/api/boards/${boardId}`, { method: 'DELETE' }),

  async createColumn(boardId: number, input: CreateColumnInput): Promise<BoardColumn> {
    const result = await apiRequest<{ column: BoardColumn }>(`/api/boards/${boardId}/columns`, {
      method: 'POST',
      body: input,
    });
    return result.column;
  },

  async updateColumn(
    columnId: number,
    input: { name?: string; position?: number },
  ): Promise<BoardColumn> {
    const result = await apiRequest<{ column: BoardColumn }>(`/api/columns/${columnId}`, {
      method: 'PATCH',
      body: input,
    });
    return result.column;
  },

  deleteColumn: (columnId: number) =>
    apiRequest<void>(`/api/columns/${columnId}`, { method: 'DELETE' }),

  async createCard(columnId: number, input: CreateCardInput): Promise<BoardCard> {
    const result = await apiRequest<{ card: BoardCard }>(`/api/columns/${columnId}/cards`, {
      method: 'POST',
      body: input,
    });
    return result.card;
  },

  async updateCard(cardId: number, input: UpdateCardInput): Promise<BoardCard> {
    const result = await apiRequest<{ card: BoardCard }>(`/api/cards/${cardId}`, {
      method: 'PATCH',
      body: input,
    });
    return result.card;
  },

  deleteCard: (cardId: number) => apiRequest<void>(`/api/cards/${cardId}`, { method: 'DELETE' }),
};
