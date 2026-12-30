import Model from 'flarum/common/Model';
import type User from 'flarum/common/models/User';

export default class TraderStats extends Model {
  positiveCount = Model.attribute<number>('positiveCount');
  negativeCount = Model.attribute<number>('negativeCount');
  neutralCount = Model.attribute<number>('neutralCount');
  score = Model.attribute<number>('score');
  lastUpdated = Model.attribute('lastUpdated', Model.transformDate);

  user = Model.hasOne<User>('user');
}
