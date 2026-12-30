import Extend from 'flarum/common/extenders';
import User from 'flarum/common/models/User';
import commonExtend from '../common/extend';
import TraderFeedbackPage from './Pages/ProfilePage';
import UserPageResolver from 'flarum/forum/resolvers/UserPageResolver';

export default [
  ...commonExtend,
  new Extend.Routes().add('user.feedbacks', '/u/:username/feedbacks', TraderFeedbackPage, UserPageResolver),
  new Extend.Model(User)
    .hasOne('traderStats')
    .hasMany('feedbacksReceived')
    .hasMany('feedbacksGiven')
    .attribute('canGiveFeedback')
    .attribute('canReportFeedback')
    .attribute('canDeleteFeedback')
    .attribute('canModerateFeedback')
    .attribute('traderFeedbackCount')
    .attribute('pendingFeedbackCount')
    .attribute('pendingReportCount'),
];
