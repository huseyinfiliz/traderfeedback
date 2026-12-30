import Extend from 'flarum/common/extenders';
import Feedback from './models/Feedback';
import TraderStats from './models/TraderStats';
import FeedbackReport from './models/FeedbackReport';

export default [
  new Extend.Store().add('trader-feedbacks', Feedback).add('trader-stats', TraderStats).add('feedback-reports', FeedbackReport),
];
