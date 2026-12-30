import app from 'flarum/forum/app';
import Avatar from 'flarum/common/components/Avatar';
import Link from 'flarum/common/components/Link';
import type User from 'flarum/common/models/User';

export interface FeedbackUserDisplayProps {
  user?: User | null;
  userId?: string | number;
}

export default class FeedbackUserDisplay {
  static view(props: FeedbackUserDisplayProps) {
    const user = props.user || (props.userId ? app.store.getById<User>('users', String(props.userId)) : undefined);
    const displayName = user
      ? user.displayName() || user.username()
      : props.userId
        ? String(app.translator.trans('huseyinfiliz-traderfeedback.forum.feedback_item.user_id_format', { id: props.userId }))
        : String(app.translator.trans('huseyinfiliz-traderfeedback.forum.feedback_item.unknown_user'));

    const avatarElement = user ? (
      <Avatar user={user} className="FeedbackItem-avatar" />
    ) : (
      <Avatar user={null} className="FeedbackItem-avatar" />
    );

    const usernameElement = <span className="FeedbackItem-username">{displayName}</span>;

    if (user) {
      const userProfileLink = app.route.user(user);

      return (
        <div className="FeedbackItem-user">
          <Link href={userProfileLink} className="FeedbackItem-userLink">
            {avatarElement}
          </Link>
          <Link href={userProfileLink} className="FeedbackItem-userLink">
            {usernameElement}
          </Link>
        </div>
      );
    }

    return (
      <div className="FeedbackItem-user">
        {avatarElement}
        {usernameElement}
      </div>
    );
  }
}
