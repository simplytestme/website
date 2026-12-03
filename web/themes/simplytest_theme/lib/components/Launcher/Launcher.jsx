import { useState } from 'react';

import LaunchForm from './LaunchForm';

/**
 * The page a launch link opens, with its project already filled in.
 */
function Launcher() {
  const [errors, setErrors] = useState([]);

  return (
    <div className="flex flex-col gap-6 px-6 pb-20 pt-8 lg:px-16">
      <h1 className="m-0 text-3xl font-bold tracking-tight text-st-body">
        Launch a project
      </h1>
      <LaunchForm errors={errors} setErrors={setErrors} />
    </div>
  );
}

export default Launcher;
