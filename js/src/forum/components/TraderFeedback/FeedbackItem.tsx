import app from 'flarum/forum/app';
import Component from 'flarum/common/Component';
import Button from 'flarum/common/components/Button';
import Icon from 'flarum/common/components/Icon';
import humanTime from 'flarum/common/helpers/humanTime';
import FeedbackUserDisplay from './FeedbackUserDisplay';
import type { ComponentAttrs } from 'flarum/common/Component';
import type Feedback from '../../../common/models/Feedback';
import type { FeedbackRole, FeedbackType } from '../../../common/types';

export interface FeedbackItemAttrs extends ComponentAttrs {
  feedback: Feedback;
  onDelete: (feedback: Feedback) => void;
  onReport: (feedback: Feedback) => void;
}

export default class FeedbackItem extends Component<FeedbackItemAttrs> {
  loading: boolean = false;

  view() {
    const { feedback } = this.attrs;

    const fromUser = feedback.fromUser() || undefined;
    const fromUserId = fromUser?.id() ?? feedback.fromUserId();
    const type = (feedback.type() || 'positive') as FeedbackType;
    const role = (feedback.role() || 'buyer') as FeedbackRole;
    const createdAt = feedback.createdAt();

    return (
      <div className={`FeedbackItem FeedbackItem--${type}`}>
        <div className="FeedbackItem-header">
          <div className="FeedbackItem-headerLeft">
            {FeedbackUserDisplay.view({
              user: fromUser,
              userId: fromUserId,
            })}

            {this.renderTypeBadge(type)}
            {this.renderRoleBadge(role)}
          </div>

          <div className="FeedbackItem-headerRight">
            {createdAt && <span className="FeedbackItem-date">{humanTime(createdAt)}</span>}
            {this.renderDiscussionLink(feedback)}
          </div>
        </div>

        <div className="FeedbackItem-comment">
          {feedback.comment() || app.translator.trans('huseyinfiliz-traderfeedback.forum.feedback_item.no_comment')}
        </div>

        {this.renderActions(feedback, fromUserId)}
      </div>
    );
  }

  renderTypeBadge(type: FeedbackType) {
    const icons = {
      positive: 'fas fa-thumbs-up',
      neutral: 'fas fa-minus',
      negative: 'fas fa-thumbs-down',
    };

    const text = app.translator.trans(`huseyinfiliz-traderfeedback.forum.form.type_${type}`);

    return (
      <span className={`FeedbackItem-type FeedbackItem-type--${type}`}>
        <Icon name={icons[type]} className="FeedbackItem-typeIcon" />
        <span className="FeedbackItem-typeText">{text}</span>
      </span>
    );
  }

  renderRoleBadge(role: FeedbackRole) {
    const icons = {
      buyer: 'fas fa-cart-shopping',
      seller: 'fas fa-store',
      trader: 'fas fa-right-left',
    };

    const text = app.translator.trans(`huseyinfiliz-traderfeedback.forum.feedback_item.as_${role}`);

    return (
      <span className="FeedbackItem-role">
        <Icon name={icons[role]} className="FeedbackItem-roleIcon" />
        <span className="FeedbackItem-roleText">{text}</span>
      </span>
    );
  }

  renderDiscussionLink(feedback: Feedback) {
    const discussionId = feedback.discussionId();
    if (!discussionId) {
      return null;
    }

    if (feedback.discussionExists() === false) {
      return (
        <span className="FeedbackItem-discussionLink FeedbackItem-discussionLink--deleted">
          <Icon name="fas fa-link-slash" />
        </span>
      );
    }

    if (feedback.canViewDiscussion() === false) {
      return (
        <span className="FeedbackItem-discussionLink FeedbackItem-discussionLink--locked">
          <Icon name="fas fa-lock" />
        </span>
      );
    }

    return (
      <a
        href={app.route('discussion', { id: discussionId })}
        className="FeedbackItem-discussionLink"
        target="_blank"
        rel="noopener noreferrer"
      >
        <Icon name="fas fa-arrow-up-right-from-square" />
        <span className="FeedbackItem-discussionLinkText">
          {app.translator.trans('huseyinfiliz-traderfeedback.forum.feedback_item.discussion_link')}
        </span>
        <span className="FeedbackItem-discussionLinkTextShort">
          {app.translator.trans('huseyinfiliz-traderfeedback.forum.feedback_item.discussion_link_short')}
        </span>
      </a>
    );
  }

  renderActions(feedback: Feedback, fromUserId: string | number) {
    const currentUser = app.session.user;
    if (!currentUser) return null;

    const canReport = feedback.canReport() === true;
    const canDelete = feedback.canDelete() === true;
    const isOwn = currentUser.id() === String(fromUserId);

    if (!canReport && !canDelete) {
      return null;
    }

    return (
      <div className="FeedbackItem-actions">
        {!isOwn && canReport && (
          <Button
            className="Button Button--link FeedbackItem-reportBtn"
            icon="fas fa-flag"
            onclick={() => this.attrs.onReport(feedback)}
            title={app.translator.trans('huseyinfiliz-traderfeedback.forum.feedback_item.report_button')}
          >
            <span className="FeedbackItem-actionText">
              {app.translator.trans('huseyinfiliz-traderfeedback.forum.feedback_item.report_button')}
            </span>
          </Button>
        )}

        {canDelete && (
          <Button
            className="Button Button--link Button--danger FeedbackItem-deleteBtn"
            icon="fas fa-trash"
            onclick={() => this.attrs.onDelete(feedback)}
            title={app.translator.trans('huseyinfiliz-traderfeedback.forum.feedback_item.delete_button')}
          >
            <span className="FeedbackItem-actionText">
              {app.translator.trans('huseyinfiliz-traderfeedback.forum.feedback_item.delete_button')}
            </span>
          </Button>
        )}
      </div>
    );
  }
}
