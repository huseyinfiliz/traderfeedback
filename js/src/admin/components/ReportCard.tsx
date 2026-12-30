import app from 'flarum/admin/app';
import Component from 'flarum/common/Component';
import Button from 'flarum/common/components/Button';
import Avatar from 'flarum/common/components/Avatar';
import Icon from 'flarum/common/components/Icon';
import humanTime from 'flarum/common/helpers/humanTime';
import type { ComponentAttrs } from 'flarum/common/Component';
import type FeedbackReport from '../../common/models/FeedbackReport';

interface ReportCardAttrs extends ComponentAttrs {
  report: FeedbackReport;
  onDismiss: (report: FeedbackReport) => void;
  onDelete: (report: FeedbackReport) => void;
}

export default class ReportCard extends Component<ReportCardAttrs> {
  view() {
    const { report, onDismiss, onDelete } = this.attrs;

    const reporter = report.reporter() || undefined;
    const feedback = report.feedback() || undefined;
    const fromUser = feedback?.fromUser() || undefined;
    const toUser = feedback?.toUser() || undefined;
    const fromUserId = fromUser?.id() ?? feedback?.fromUserId();
    const toUserId = toUser?.id() ?? feedback?.toUserId();
    const date = report.createdAt() || report.updatedAt();
    const reason = report.reason();
    const fbType = feedback?.type() || 'positive';
    const fbComment = feedback?.comment();

    const badgeClass = fbType === 'positive' ? 'Badge--success' : fbType === 'negative' ? 'Badge--danger' : 'Badge--warning';
    const typeIcon = fbType === 'positive' ? 'thumbs-up' : fbType === 'negative' ? 'thumbs-down' : 'minus';

    return (
      <div className="ReportCard">
        <div className="ReportCard-header">
          <div className="ReportCard-reporter">
            {reporter && <Avatar user={reporter} />}
            <strong>
              {reporter ? reporter.displayName() : app.translator.trans('huseyinfiliz-traderfeedback.admin.reports.unknown_user')}
            </strong>
          </div>

          {date && (
            <span className="ReportCard-dateBadge">
              <Icon name="far fa-clock" />
              <span>{humanTime(date)}</span>
            </span>
          )}
        </div>

        {reason && (
          <div className="ReportCard-reason">
            <strong>{app.translator.trans('huseyinfiliz-traderfeedback.admin.reports.reason_label')}</strong>
            <p>{reason}</p>
          </div>
        )}

        {feedback && (
          <div className="ReportCard-feedback">
            <div className="ReportCard-feedbackHeader">
              <div className="ReportCard-feedbackHeader-left">
                <span>{app.translator.trans('huseyinfiliz-traderfeedback.admin.reports.reported_feedback_label')}</span>
                <span className={`Badge ${badgeClass}`}>
                  <Icon name={`fas fa-${typeIcon}`} />
                </span>
              </div>
            </div>

            <div className="ReportCard-feedbackUsers">
              {fromUser && <Avatar user={fromUser} />}
              <span>
                {fromUser
                  ? fromUser.displayName()
                  : app.translator.trans('huseyinfiliz-traderfeedback.admin.reports.user_id_format', { id: fromUserId })}
              </span>
              <Icon name="fas fa-arrow-right" />
              {toUser && <Avatar user={toUser} />}
              <span>
                {toUser
                  ? toUser.displayName()
                  : app.translator.trans('huseyinfiliz-traderfeedback.admin.reports.user_id_format', { id: toUserId })}
              </span>
            </div>

            {fbComment && (
              <div className="ReportCard-feedbackComment">
                <p>{fbComment}</p>
              </div>
            )}
          </div>
        )}

        <div className="ReportCard-actions">
          <Button className="Button Button--primary" icon="fas fa-check" onclick={() => onDismiss(report)}>
            {app.translator.trans('huseyinfiliz-traderfeedback.admin.reports.dismiss_button')}
          </Button>
          <Button className="Button" icon="fas fa-trash" onclick={() => onDelete(report)}>
            {app.translator.trans('huseyinfiliz-traderfeedback.admin.reports.delete_button')}
          </Button>
        </div>
      </div>
    );
  }
}
