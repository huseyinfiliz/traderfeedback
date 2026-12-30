import Model from 'flarum/common/Model';
import type User from 'flarum/common/models/User';
import type Discussion from 'flarum/common/models/Discussion';
import type { FeedbackRole, FeedbackType } from '../types';

export default class Feedback extends Model {
  type = Model.attribute<FeedbackType>('type');
  role = Model.attribute<FeedbackRole>('role');
  comment = Model.attribute<string>('comment');
  isApproved = Model.attribute<boolean>('isApproved');
  fromUserId = Model.attribute<number>('fromUserId');
  toUserId = Model.attribute<number>('toUserId');
  discussionId = Model.attribute<number | null>('discussionId');
  approvedById = Model.attribute<number | null>('approvedById');
  createdAt = Model.attribute('createdAt', Model.transformDate);
  updatedAt = Model.attribute('updatedAt', Model.transformDate);
  discussionExists = Model.attribute<boolean>('discussionExists');
  canViewDiscussion = Model.attribute<boolean>('canViewDiscussion');
  canEdit = Model.attribute<boolean>('canEdit');
  canDelete = Model.attribute<boolean>('canDelete');
  canReport = Model.attribute<boolean>('canReport');
  canModerate = Model.attribute<boolean>('canModerate');

  fromUser = Model.hasOne<User>('fromUser');
  toUser = Model.hasOne<User>('toUser');
  discussion = Model.hasOne<Discussion>('discussion');
  approvedBy = Model.hasOne<User>('approvedBy');
}
