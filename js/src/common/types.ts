export type FeedbackType = 'positive' | 'neutral' | 'negative';
export type FeedbackRole = 'buyer' | 'seller' | 'trader';

export interface ProfileStats {
  score: number;
  positive_count: number;
  neutral_count: number;
  negative_count: number;
}
