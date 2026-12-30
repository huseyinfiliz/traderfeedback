import Model from 'flarum/common/Model';
import type User from 'flarum/common/models/User';
import type Feedback from './Feedback';

export default class FeedbackReport extends Model {
  reason = Model.attribute<string>('reason');
  resolved = Model.attribute<boolean>('resolved');
  createdAt = Model.attribute('createdAt', Model.transformDate);
  updatedAt = Model.attribute('updatedAt', Model.transformDate);

  reporter = Model.hasOne<User>('reporter');
  feedback = Model.hasOne<Feedback>('feedback');
  resolvedBy = Model.hasOne<User>('resolvedBy');
}
