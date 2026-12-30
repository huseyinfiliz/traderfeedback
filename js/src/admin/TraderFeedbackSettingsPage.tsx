import app from 'flarum/admin/app';
import AdminPage from 'flarum/admin/components/AdminPage';
import ExtensionPage, { type ExtensionPageAttrs } from 'flarum/admin/components/ExtensionPage';
import LoadingIndicator from 'flarum/common/components/LoadingIndicator';
import Icon from 'flarum/common/components/Icon';
import type { TabItem } from 'flarum/common/components/Tabs';
import extractText from 'flarum/common/utils/extractText';
import type ItemList from 'flarum/common/utils/ItemList';
import type Mithril from 'mithril';
import type Feedback from '../common/models/Feedback';
import type FeedbackReport from '../common/models/FeedbackReport';
import StatsCards from './components/StatsCards';
import FeedbackCard from './components/FeedbackCard';
import ReportCard from './components/ReportCard';
import SettingsTab from './components/SettingsTab';

const TRADER_TABS = new Set(['settings', 'approvals', 'reports']);

export default class TraderFeedbackSettingsPage extends ExtensionPage {
  loadingApprovals: boolean = false;
  loadingReports: boolean = false;
  approvalsLoaded: boolean = false;
  reportsLoaded: boolean = false;
  reports: FeedbackReport[] = [];
  pendingFeedbacks: Feedback[] = [];
  pendingFeedbacksCount: number = 0;
  reportsCount: number = 0;
  stats: { total: number; positive: number; neutral: number; negative: number } | null = null;

  // Transient state for the badge preview.
  customFormatPreview: Mithril.Children = '';
  customFormatError: Mithril.Children = '';
  customFormatTextarea: HTMLTextAreaElement | null = null;

  oninit(vnode: Mithril.Vnode<ExtensionPageAttrs, this>) {
    super.oninit(vnode);

    // Register badge settings with ExtensionPage's settings store.
    this.setting('huseyinfiliz.traderfeedback.badgeFormat', 'percentage');
    this.setting('huseyinfiliz.traderfeedback.badgeCustomFormat', '{total} ({score}%) - {positive}P / {neutral}N / {negative}N');
    this.setting('huseyinfiliz.traderfeedback.badgeCustomPrefix', '');
    this.setting('huseyinfiliz.traderfeedback.badgeTagFilter', '[]');
    this.setting('huseyinfiliz.traderfeedback.badgeOnlyFirstPost', '0');

    // Compute the initial preview synchronously.
    this.validateAndPreview(this.setting('huseyinfiliz.traderfeedback.badgeCustomFormat')() || '');

    this.loadStats();

    if (this.activePageTab === 'approvals') {
      this.loadPendingFeedbacks();
    } else if (this.activePageTab === 'reports') {
      this.loadReports();
    }
  }

  hasUnsavedSettings(): boolean {
    return Object.keys(this.dirty()).some(
      (key) => app.data.settings[key] !== undefined || this.settings[key]() !== this.initialValues.get(key)
    );
  }

  pageTabItems(): ItemList<TabItem> {
    const items = super.pageTabItems();
    const unsaved = this.hasUnsavedSettings();
    const unsavedLabel = extractText(app.translator.trans('core.admin.extension.unsaved_changes'));

    items.add(
      'settings',
      {
        id: 'settings',
        label: app.translator.trans('huseyinfiliz-traderfeedback.admin.tabs.settings'),
        icon: 'fas fa-gear',
        indicator: unsaved,
        indicatorLabel: unsaved ? unsavedLabel : undefined,
      },
      100
    );

    items.add(
      'approvals',
      {
        id: 'approvals',
        label: app.translator.trans('huseyinfiliz-traderfeedback.admin.tabs.approvals'),
        icon: 'fas fa-circle-check',
        badge: this.pendingFeedbacksCount > 0 ? this.pendingFeedbacksCount : undefined,
      },
      90
    );

    items.add(
      'reports',
      {
        id: 'reports',
        label: app.translator.trans('huseyinfiliz-traderfeedback.admin.tabs.reports'),
        icon: 'fas fa-flag',
        badge: this.reportsCount > 0 ? this.reportsCount : undefined,
      },
      80
    );

    return items;
  }

  pageTabs(vnode: Mithril.VnodeDOM<ExtensionPageAttrs, this>, tabs: TabItem[]): Mithril.Children {
    return (
      <div className="ExtensionPage-tabs">
        <div className="container">
          <StatsCards stats={this.stats} />
          {AdminPage.prototype.pageTabs.call(this, vnode, tabs)}
        </div>
      </div>
    );
  }

  changePageTab(tab: string) {
    super.changePageTab(tab);

    if (tab === 'approvals' && !this.approvalsLoaded) {
      this.loadPendingFeedbacks();
    } else if (tab === 'reports' && !this.reportsLoaded) {
      this.loadReports();
    }
  }

  pageTabContent(tab: string, vnode: Mithril.VnodeDOM<ExtensionPageAttrs, this>): Mithril.Children {
    if (!TRADER_TABS.has(tab)) {
      return super.pageTabContent(tab, vnode);
    }

    let content: Mithril.Children;

    switch (tab) {
      case 'approvals':
        content = <div className="TraderFeedbackPage-panel">{this.approvalsContent()}</div>;
        break;
      case 'reports':
        content = <div className="TraderFeedbackPage-panel">{this.reportsContent()}</div>;
        break;
      case 'settings':
      default:
        content = (
          <SettingsTab
            buildSettingComponent={this.buildSettingComponent.bind(this)}
            submitButton={this.submitButton.bind(this)}
            resetButton={this.resetTraderSettingsButton.bind(this)}
            page={this}
          />
        );
        break;
    }

    return <div className="ExtensionPage-settings TraderFeedbackAdminSettings">{content}</div>;
  }

  resetTraderSettingsButton(): Mithril.Children {
    const items = [
      {
        key: 'huseyinfiliz.traderfeedback.requireApproval',
        label: app.translator.trans('huseyinfiliz-traderfeedback.admin.settings.require_approval_label'),
      },
      {
        key: 'huseyinfiliz.traderfeedback.allowNegative',
        label: app.translator.trans('huseyinfiliz-traderfeedback.admin.settings.allow_negative_label'),
      },
      {
        key: 'huseyinfiliz.traderfeedback.requireDiscussion',
        label: app.translator.trans('huseyinfiliz-traderfeedback.admin.settings.require_discussion_label'),
      },
      {
        key: 'huseyinfiliz.traderfeedback.onePerDiscussion',
        label: app.translator.trans('huseyinfiliz-traderfeedback.admin.settings.one_per_discussion_label'),
      },
      {
        key: 'huseyinfiliz.traderfeedback.minLength',
        label: app.translator.trans('huseyinfiliz-traderfeedback.admin.settings.min_length_label'),
      },
      {
        key: 'huseyinfiliz.traderfeedback.maxLength',
        label: app.translator.trans('huseyinfiliz-traderfeedback.admin.settings.max_length_label'),
      },
      {
        key: 'huseyinfiliz.traderfeedback.minDays',
        label: app.translator.trans('huseyinfiliz-traderfeedback.admin.settings.min_days_label'),
      },
      {
        key: 'huseyinfiliz.traderfeedback.minPosts',
        label: app.translator.trans('huseyinfiliz-traderfeedback.admin.settings.min_posts_label'),
      },
      {
        key: 'huseyinfiliz.traderfeedback.showFeedbackInPostMenu',
        label: app.translator.trans('huseyinfiliz-traderfeedback.admin.settings.show_feedback_in_post_menu_label'),
      },
      {
        key: 'huseyinfiliz.traderfeedback.showFeedbackBelowReply',
        label: app.translator.trans('huseyinfiliz-traderfeedback.admin.settings.show_feedback_below_reply_label'),
      },
      {
        key: 'huseyinfiliz.traderfeedback.showFeedbackInPostFooter',
        label: app.translator.trans('huseyinfiliz-traderfeedback.admin.settings.show_feedback_in_post_footer_label'),
      },
      {
        key: 'huseyinfiliz.traderfeedback.footerOnlyFirstPost',
        label: app.translator.trans('huseyinfiliz-traderfeedback.admin.settings.footer_only_first_post_label'),
      },
      {
        key: 'huseyinfiliz.traderfeedback.feedbackActionTagFilter',
        label: app.translator.trans('huseyinfiliz-traderfeedback.admin.settings.feedback_action_tag_filter_label'),
      },
      {
        key: 'huseyinfiliz.traderfeedback.feedbackOnlyWhenLocked',
        label: app.translator.trans('huseyinfiliz-traderfeedback.admin.settings.feedback_only_when_locked_label'),
      },
      {
        key: 'huseyinfiliz.traderfeedback.showBadgeInPosts',
        label: app.translator.trans('huseyinfiliz-traderfeedback.admin.settings.show_badge_in_posts_label'),
      },
      {
        key: 'huseyinfiliz.traderfeedback.badgeCustomPrefix',
        label: app.translator.trans('huseyinfiliz-traderfeedback.admin.settings.badge_custom_prefix_label'),
      },
      {
        key: 'huseyinfiliz.traderfeedback.badgeFormat',
        label: app.translator.trans('huseyinfiliz-traderfeedback.admin.settings.badge_format_label'),
      },
      {
        key: 'huseyinfiliz.traderfeedback.badgeCustomFormat',
        label: app.translator.trans('huseyinfiliz-traderfeedback.admin.settings.badge_custom_format_label'),
      },
      {
        key: 'huseyinfiliz.traderfeedback.badgeTagFilter',
        label: app.translator.trans('huseyinfiliz-traderfeedback.admin.settings.badge_tag_filter_label'),
      },
      {
        key: 'huseyinfiliz.traderfeedback.badgeOnlyFirstPost',
        label: app.translator.trans('huseyinfiliz-traderfeedback.admin.settings.badge_only_first_post_label'),
      },
    ];

    const title = extractText(
      app.translator.trans('core.admin.extension.reset_settings.title_extension', {
        extensionTitle: this.extension.extra['flarum-extension'].title,
      })
    );

    return this.resetButton(items, title, this.extension.id);
  }

  approvalsContent(): Mithril.Children {
    if (this.loadingApprovals) {
      return <LoadingIndicator />;
    }

    if (this.pendingFeedbacks.length === 0) {
      return (
        <div className="EmptyState">
          <div className="EmptyState-icon">
            <Icon name="fas fa-circle-check" />
          </div>
          <h3>{app.translator.trans('huseyinfiliz-traderfeedback.admin.approvals.title')}</h3>
          <p>{app.translator.trans('huseyinfiliz-traderfeedback.admin.approvals.no_approvals')}</p>
        </div>
      );
    }

    return (
      <div className="FeedbackList">
        {this.pendingFeedbacks.map((feedback) => (
          <FeedbackCard
            key={feedback.id()}
            feedback={feedback}
            onApprove={(fb: Feedback) => this.approveFeedback(fb)}
            onReject={(fb: Feedback) => this.rejectFeedback(fb)}
          />
        ))}
      </div>
    );
  }

  reportsContent(): Mithril.Children {
    if (this.loadingReports) {
      return <LoadingIndicator />;
    }

    if (this.reports.length === 0) {
      return (
        <div className="EmptyState">
          <div className="EmptyState-icon">
            <Icon name="fas fa-shield-halved" />
          </div>
          <h3>{app.translator.trans('huseyinfiliz-traderfeedback.admin.reports.title')}</h3>
          <p>{app.translator.trans('huseyinfiliz-traderfeedback.admin.reports.no_reports')}</p>
        </div>
      );
    }

    return (
      <div className="ReportList">
        {this.reports.map((report) => (
          <ReportCard
            key={report.id()}
            report={report}
            onDismiss={(r: FeedbackReport) => this.dismissReport(r)}
            onDelete={(r: FeedbackReport) => this.deleteReportedFeedback(r)}
          />
        ))}
      </div>
    );
  }

  loadStats() {
    app
      .request<{
        data?: {
          attributes?: {
            total?: number;
            positive?: number;
            neutral?: number;
            negative?: number;
            pendingFeedbacks?: number;
            pendingReports?: number;
          };
        };
      }>({
        method: 'GET',
        url: app.forum.attribute('apiUrl') + '/trader-stats/summary',
      })
      .then((response) => {
        const attrs = response.data?.attributes || {};

        this.stats = {
          total: attrs.total || 0,
          positive: attrs.positive || 0,
          neutral: attrs.neutral || 0,
          negative: attrs.negative || 0,
        };

        if (attrs.pendingFeedbacks !== undefined) {
          this.pendingFeedbacksCount = attrs.pendingFeedbacks;
        }
        if (attrs.pendingReports !== undefined) {
          this.reportsCount = attrs.pendingReports;
        }

        m.redraw();
      })
      .catch(() => {
        this.stats = { total: 0, positive: 0, neutral: 0, negative: 0 };
        m.redraw();
      });
  }

  loadPendingFeedbacks() {
    this.loadingApprovals = true;
    m.redraw();

    app.store
      .find<Feedback[]>('trader-feedbacks', {
        filter: { status: 'pending' },
        sort: '-createdAt',
        page: { limit: 50 },
      })
      .then((results) => {
        this.pendingFeedbacks = Array.isArray(results) ? results : [];
        this.pendingFeedbacksCount = this.pendingFeedbacks.length;
        this.approvalsLoaded = true;
        this.loadingApprovals = false;
        m.redraw();
      })
      .catch(() => {
        this.loadingApprovals = false;
        m.redraw();
      });
  }

  loadReports() {
    this.loadingReports = true;
    m.redraw();

    app.store
      .find<FeedbackReport[]>('feedback-reports', {
        sort: '-createdAt',
        page: { limit: 50 },
      })
      .then((results) => {
        this.reports = Array.isArray(results) ? results : [];
        this.reportsCount = this.reports.length;
        this.reportsLoaded = true;
        this.loadingReports = false;
        m.redraw();
      })
      .catch(() => {
        app.alerts.show({ type: 'error' }, app.translator.trans('huseyinfiliz-traderfeedback.admin.reports.load_error'));
        this.loadingReports = false;
        m.redraw();
      });
  }

  async approveFeedback(feedback: Feedback) {
    if (
      !(await app.confirm({
        message: app.translator.trans('huseyinfiliz-traderfeedback.admin.approvals.confirm_approve'),
        confirmText: app.translator.trans('huseyinfiliz-traderfeedback.admin.approvals.approve_button'),
      }))
    ) {
      return;
    }

    app
      .request({
        method: 'POST',
        url: `${app.forum.attribute('apiUrl')}/trader-feedbacks/${feedback.id()}/approve`,
      })
      .then(() => {
        app.alerts.show({ type: 'success' }, app.translator.trans('huseyinfiliz-traderfeedback.admin.approvals.approved_success'));
        this.pendingFeedbacks = this.pendingFeedbacks.filter((f) => f.id() !== feedback.id());
        this.pendingFeedbacksCount = this.pendingFeedbacks.length;
        this.loadStats();
        m.redraw();
      })
      .catch(() => {
        app.alerts.show({ type: 'error' }, app.translator.trans('huseyinfiliz-traderfeedback.admin.approvals.approved_error'));
      });
  }

  async rejectFeedback(feedback: Feedback) {
    if (
      !(await app.confirm({
        message: app.translator.trans('huseyinfiliz-traderfeedback.admin.approvals.confirm_reject'),
        confirmText: app.translator.trans('huseyinfiliz-traderfeedback.admin.approvals.reject_button'),
        danger: true,
      }))
    ) {
      return;
    }

    app
      .request({
        method: 'POST',
        url: `${app.forum.attribute('apiUrl')}/trader-feedbacks/${feedback.id()}/reject`,
      })
      .then(() => {
        app.alerts.show({ type: 'success' }, app.translator.trans('huseyinfiliz-traderfeedback.admin.approvals.rejected_success'));
        this.pendingFeedbacks = this.pendingFeedbacks.filter((f) => f.id() !== feedback.id());
        this.pendingFeedbacksCount = this.pendingFeedbacks.length;
        this.loadStats();
        m.redraw();
      })
      .catch(() => {
        app.alerts.show({ type: 'error' }, app.translator.trans('huseyinfiliz-traderfeedback.admin.approvals.rejected_error'));
      });
  }

  async dismissReport(report: FeedbackReport) {
    if (
      !(await app.confirm({
        message: app.translator.trans('huseyinfiliz-traderfeedback.admin.reports.confirm_dismiss'),
        confirmText: app.translator.trans('huseyinfiliz-traderfeedback.admin.reports.dismiss_button'),
      }))
    ) {
      return;
    }

    app
      .request({
        method: 'POST',
        url: `${app.forum.attribute('apiUrl')}/feedback-reports/${report.id()}/dismiss`,
      })
      .then(() => {
        app.alerts.show({ type: 'success' }, app.translator.trans('huseyinfiliz-traderfeedback.admin.reports.dismissed_success'));
        this.reports = this.reports.filter((r) => r.id() !== report.id());
        this.reportsCount = this.reports.length;
        this.loadStats();
        m.redraw();
      })
      .catch(() => {
        app.alerts.show({ type: 'error' }, app.translator.trans('huseyinfiliz-traderfeedback.admin.reports.dismissed_error'));
      });
  }

  async deleteReportedFeedback(report: FeedbackReport) {
    if (
      !(await app.confirm({
        message: app.translator.trans('huseyinfiliz-traderfeedback.admin.reports.confirm_delete'),
        confirmText: app.translator.trans('huseyinfiliz-traderfeedback.admin.reports.delete_button'),
        danger: true,
      }))
    ) {
      return;
    }

    app
      .request({
        method: 'POST',
        url: `${app.forum.attribute('apiUrl')}/feedback-reports/${report.id()}/reject`,
      })
      .then(() => {
        app.alerts.show({ type: 'success' }, app.translator.trans('huseyinfiliz-traderfeedback.admin.reports.deleted_success'));
        this.reports = this.reports.filter((r) => r.id() !== report.id());
        this.reportsCount = this.reports.length;
        this.loadStats();
        m.redraw();
      })
      .catch(() => {
        app.alerts.show({ type: 'error' }, app.translator.trans('huseyinfiliz-traderfeedback.admin.reports.deleted_error'));
      });
  }

  // Badge format helper methods
  insertVariable(variable: string) {
    const textarea = this.customFormatTextarea;
    if (!textarea) return;

    const start = textarea.selectionStart;
    const end = textarea.selectionEnd;
    const text = this.setting('huseyinfiliz.traderfeedback.badgeCustomFormat')();

    const newText = text.substring(0, start) + variable + text.substring(end);
    this.setting('huseyinfiliz.traderfeedback.badgeCustomFormat')(newText);

    setTimeout(() => {
      textarea.selectionStart = textarea.selectionEnd = start + variable.length;
      textarea.focus();
    }, 0);

    this.validateAndPreview(newText);
    m.redraw();
  }

  validateAndPreview(template: string) {
    const validVars = ['{total}', '{score}', '{positive}', '{neutral}', '{negative}'];
    const usedVars = template.match(/\{[^}]+\}/g) || [];
    const invalidVars = usedVars.filter((v: string) => !validVars.includes(v));

    if (invalidVars.length > 0) {
      this.customFormatError = app.translator.trans('huseyinfiliz-traderfeedback.admin.settings.badge_custom_format_invalid', {
        vars: invalidVars.join(', '),
      });
      this.customFormatPreview = app.translator.trans('huseyinfiliz-traderfeedback.admin.settings.badge_custom_format_invalid_preview');
      return;
    }

    this.customFormatError = '';

    const sampleData: Record<string, number> = {
      total: 8,
      score: 88,
      positive: 5,
      neutral: 2,
      negative: 1,
    };

    let preview = template;
    Object.keys(sampleData).forEach((key) => {
      preview = preview.replace(new RegExp(`\\{${key}\\}`, 'g'), sampleData[key].toString());
    });

    this.customFormatPreview = preview;
  }
}
