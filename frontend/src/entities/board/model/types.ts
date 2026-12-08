export interface Board {
  id: number;
  name: string;
  description: string | null;
  created_at: string;
  updated_at: string;
}

export interface BoardCard {
  id: number;
  column_id: number;
  title: string;
  description: string | null;
  position: number;
  due_at: string | null;
  created_at: string;
  updated_at: string;
}

export interface BoardColumn {
  id: number;
  board_id: number;
  name: string;
  position: number;
  created_at: string;
  updated_at: string;
  cards: BoardCard[];
}

export interface BoardWithColumns extends Board {
  columns: BoardColumn[];
}

export interface CreateBoardInput {
  name: string;
  description?: string | null;
}

export interface CreateColumnInput {
  name: string;
  position?: number;
}

export interface CreateCardInput {
  title: string;
  description?: string | null;
  position?: number;
  due_at?: string | null;
}

export interface UpdateCardInput {
  title?: string;
  description?: string | null;
  position?: number;
  due_at?: string | null;
  column_id?: number;
}
