import { useState } from 'react';

import LaunchForm from './Launcher/LaunchForm';
import OneClickDemos from './OneClickDemos';

function HomePage() {
  const [errors, setErrors] = useState([]);

  return (
    <div className="flex flex-col gap-[72px] px-6 pb-20 pt-2 lg:px-16">
      <OneClickDemos setErrors={setErrors} />

      <section className="flex flex-col gap-6">
        <div className="flex flex-col gap-2 border-t border-st-line pt-6">
          <span className="eyebrow text-st-soft">
            Any project on drupal.org
          </span>
          <h2 className="m-0 text-3xl font-bold tracking-tight text-st-body">
            Or test a specific project
          </h2>
        </div>

        <LaunchForm errors={errors} setErrors={setErrors} />
      </section>
    </div>
  );
}

export default HomePage;
