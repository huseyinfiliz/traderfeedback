import app from 'flarum/admin/app';
import Extend from 'flarum/common/extenders';
import commonExtend from '../common/extend';
import TraderFeedbackSettingsPage from './TraderFeedbackSettingsPage';

export default [
  ...commonExtend,

  new Extend.Admin()
    .page(TraderFeedbackSettingsPage)
    .permission(
      () => ({
        icon: 'fas fa-comment',
        label: app.translator.trans('huseyinfiliz-traderfeedback.admin.permissions.give_feedback'),
        permission: 'huseyinfiliz-traderfeedback.give',
      }),
      'reply'
    )
    .permission(
      () => ({
        icon: 'fas fa-flag',
        label: app.translator.trans('huseyinfiliz-traderfeedback.admin.permissions.report_feedback'),
        permission: 'huseyinfiliz-traderfeedback.report',
      }),
      'reply'
    )
    .permission(
      () => ({
        icon: 'fas fa-trash',
        label: app.translator.trans('huseyinfiliz-traderfeedback.admin.permissions.delete_feedback'),
        permission: 'huseyinfiliz-traderfeedback.delete',
      }),
      'moderate'
    )
    .permission(
      () => ({
        icon: 'fas fa-shield-halved',
        label: app.translator.trans('huseyinfiliz-traderfeedback.admin.permissions.moderate_feedback'),
        permission: 'huseyinfiliz-traderfeedback.moderate',
      }),
      'moderate'
    ),
];
