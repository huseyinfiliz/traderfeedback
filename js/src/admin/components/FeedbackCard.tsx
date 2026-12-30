import app from 'flarum/admin/app';
import Component from 'flarum/common/Component';
import Button from 'flarum/common/components/Button';
import Avatar from 'flarum/common/components/Avatar';
import Icon from 'flarum/common/components/Icon';
import humanTime from 'flarum/common/helpers/humanTime';
import type { ComponentAttrs } from 'flarum/common/Component';
import type Feedback from '../../common/models/Feedback';

interface FeedbackCardAttrs extends ComponentAttrs {
  feedback: Feedback;
  onApprove: (feedback: Feedback) => void;
  onReject: (feedback: Feedback) => void;
}

export default class FeedbackCard extends Component<FeedbackCardAttrs> {
  view() {
    const { feedback, onApprove, onReject } = this.attrs;

    const fromUser = feedback.fromUser() || undefined;
    const toUser = feedback.toUser() || undefined;
    const fromUserId = fromUser?.id() ?? feedback.fromUserId();
    const toUserId = toUser?.id() ?? feedback.toUserId();
    const type = feedback.type() || 'positive';
    const role = feedback.role() || 'buyer';
    const comment = feedback.comment();
    const discussionId = feedback.discussionId();
    const date = feedback.createdAt() || feedback.updatedAt();

    const badgeClass = type === 'positive' ? 'Badge--success' : type === 'negative' ? 'Badge--danger' : 'Badge--warning';
    const typeIcon = type === 'positive' ? 'thumbs-up' : type === 'negative' ? 'thumbs-down' : 'minus';
    const roleIcon = role === 'buyer' ? 'cart-shopping' : role === 'seller' ? 'store' : 'right-left';

    return (
      <div className={`FeedbackCard FeedbackCard--${type}`}>
        <div className="FeedbackCard-header">
          <div className="FeedbackCard-users">
            <div className="FeedbackCard-user">
              {fromUser && <Avatar user={fromUser} />}
              <strong>
                {fromUser
                  ? fromUser.displayName()
                  : app.translator.trans('huseyinfiliz-traderfeedback.admin.approvals.user_id_format', { id: fromUserId })}
              </strong>
            </div>
            <Icon name="fas fa-arrow-right" className="FeedbackCard-arrow" />
            <div className="FeedbackCard-user">
              {toUser && <Avatar user={toUser} />}
              <strong>
                {toUser
                  ? toUser.displayName()
                  : app.translator.trans('huseyinfiliz-traderfeedback.admin.approvals.user_id_format', { id: toUserId })}
              </strong>
            </div>
          </div>

          <div className="FeedbackCard-meta">
            <span className={`Badge ${badgeClass}`}>
              <Icon name={`fas fa-${typeIcon}`} />
            </span>

            <span className="FeedbackCard-roleBadge">
              <Icon name={`fas fa-${roleIcon}`} />
              <span>{app.translator.trans(`huseyinfiliz-traderfeedback.admin.roles.${role}`)}</span>
            </span>

            {date && (
              <span className="FeedbackCard-dateBadge">
                <Icon name="far fa-clock" />
                <span>{humanTime(date)}</span>
              </span>
            )}
          </div>
        </div>

        {comment && (
          <div className="FeedbackCard-comment">
            <p>{comment}</p>
          </div>
        )}

        {discussionId && (
          <a
            href={app.forum.attribute('baseUrl') + '/d/' + discussionId}
            className="FeedbackCard-discussion"
            target="_blank"
            rel="noopener noreferrer"
          >
            <Icon name="fas fa-comments" />
            {app.translator.trans('huseyinfiliz-traderfeedback.admin.approvals.view_discussion')}
          </a>
        )}

        <div className="FeedbackCard-actions">
          <Button className="Button Button--primary" icon="fas fa-check" onclick={() => onApprove(feedback)}>
            {app.translator.trans('huseyinfiliz-traderfeedback.admin.approvals.approve_button')}
          </Button>
          <Button className="Button" icon="fas fa-xmark" onclick={() => onReject(feedback)}>
            {app.translator.trans('huseyinfiliz-traderfeedback.admin.approvals.reject_button')}
          </Button>
        </div>
      </div>
    );
  }
}
